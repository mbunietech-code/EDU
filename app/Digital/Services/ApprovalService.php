<?php

namespace App\Digital\Services;

use App\Digital\Models\Approval;
use App\Digital\Models\Campaign;
use App\Digital\Models\ContentItem;
use App\Digital\Models\Post;
use App\Digital\Models\Spend;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\DmSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Review queue for posts, content, campaigns and spend (p.15). Today one DMO may
 * self-approve and it is logged; officers can never approve or publish.
 */
class ApprovalService
{
    public const TYPES = [
        'post' => [Post::class, 'Post', 'digital.content.approve'],
        'content' => [ContentItem::class, 'Content', 'digital.content.approve'],
        'campaign' => [Campaign::class, 'Campaign', 'digital.campaigns.manage'],
        'spend' => [Spend::class, 'Spend', 'digital.spend'],
    ];

    public function __construct(private NotificationService $notify)
    {
    }

    public function submit(string $type, Model $doc, string $title): Approval
    {
        if (Approval::where('approvable_type', $type)->where('approvable_id', $doc->getKey())->where('status', 'pending')->exists()) {
            throw new DigitalException('This item is already waiting for review.');
        }
        $a = Approval::create(['approvable_type' => $type, 'approvable_id' => $doc->getKey(), 'title' => $title, 'status' => 'pending', 'requested_by' => auth()->id()]);
        Audit::log('approval.submitted', $doc, 'Sent for review: '.$title);
        $this->notify->notify($this->notify->holders(self::TYPES[$type][2])->reject(fn ($u) => $u->id === auth()->id()), 'approval', 'Review needed: '.$title, route('dm.approvals.index'));

        return $a;
    }

    /** @return array{0: bool, 1: string} */
    public function check(User $user, Approval $a): array
    {
        if ($a->status !== 'pending') {
            return [false, 'Already decided.'];
        }
        if (! $user->dmCan(self::TYPES[$a->approvable_type][2])) {
            return [false, 'Your role cannot approve '.strtolower(self::TYPES[$a->approvable_type][1]).' items.'];
        }
        if ((int) $a->requested_by === (int) $user->id && DmSettings::get('allow_self_approval') !== '1') {
            return [false, 'Self-approval is switched off: another approver must decide.'];
        }

        return [true, (int) $a->requested_by === (int) $user->id ? 'Self-approval (logged).' : 'You can decide.'];
    }

    public function document(Approval $a): Model
    {
        return (self::TYPES[$a->approvable_type][0])::findOrFail($a->approvable_id);
    }

    /** approve | changes | reject. Applies to the source item exactly once (status guard in a transaction). */
    public function decide(Approval $a, string $action, ?string $comment): void
    {
        $user = auth()->user();
        [$ok, $why] = $this->check($user, $a);
        if (! $ok) {
            Audit::log('approval.blocked', $a, 'Decision blocked: '.$why.' · '.$a->title);
            throw new DigitalException($why);
        }
        if (in_array($action, ['changes', 'reject'], true) && trim((string) $comment) === '') {
            throw new DigitalException('Add a note so the author knows what to change.');
        }
        $status = ['approve' => 'approved', 'changes' => 'changes_requested', 'reject' => 'rejected'][$action] ?? throw new DigitalException('Unknown decision.');
        $self = (int) $a->requested_by === (int) $user->id;

        DB::transaction(function () use ($a, $status, $comment, $user, $self) {
            $a = Approval::lockForUpdate()->find($a->id);
            if ($a->status !== 'pending') {
                throw new DigitalException('Already decided.');
            }
            $a->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'comment' => $comment, 'self_approved' => $self && $status === 'approved']);
            $doc = $this->document($a);
            $this->apply($a->approvable_type, $doc, $status, $user, $self);
            Audit::log('approval.'.$status, $doc, $a->title.' '.str_replace('_', ' ', $status).($self ? ' (self-approved)' : '').($comment ? ': '.$comment : ''));
        });
        if ($a->requested_by && (int) $a->requested_by !== (int) $user->id) {
            $this->notify->notify((int) $a->requested_by, 'decision', $a->title.': '.str_replace('_', ' ', $status), route('dm.approvals.index', ['tab' => 'mine']));
        }
    }

    private function apply(string $type, Model $doc, string $status, User $user, bool $self): void
    {
        $approved = $status === 'approved';
        match ($type) {
            'post' => $doc->update($approved ? ['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'self_approved' => $self]
                : ['status' => $status === 'rejected' ? 'archived' : 'changes_requested']),
            'content' => $doc->update(['status' => $approved ? 'approved' : 'draft']),
            'campaign' => $doc->update(['status' => $approved ? 'active' : 'draft']),
            'spend' => $doc->update($approved ? ['status' => 'approved', 'approved_by' => $user->id] : ['status' => 'rejected']),
        };
    }

    public function inbox(User $user)
    {
        return Approval::with('requester')->where('status', 'pending')->latest('id')->get()
            ->filter(fn ($a) => $user->dmCan(self::TYPES[$a->approvable_type][2]))->values();
    }
}
