<?php

namespace App\Hr\Services;

use App\Hr\Models\Announcement;
use App\Hr\Models\AnnouncementRead;
use App\Hr\Models\Asset;
use App\Hr\Models\AssetAssignment;
use App\Hr\Models\CaseNote;
use App\Hr\Models\ExitCase;
use App\Hr\Models\ExitTask;
use App\Hr\Models\HrCase;
use App\Hr\Models\HrRequest;
use App\Hr\Models\Message;
use App\Hr\Models\Person;
use App\Hr\Models\Policy;
use App\Hr\Models\PolicyAck;
use App\Hr\Models\PolicyVersion;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\Numbering;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Assets (17), offboarding (18), announcements (19), policies (21), cases (15), requests (16), messages. */
class OperationsService
{
    public function __construct(private ApprovalService $approvals)
    {
    }

    // ---------- Assets ----------

    public function assign(Asset $asset, int $staffId, ?string $dueBack, ?string $condition): AssetAssignment
    {
        return DB::transaction(function () use ($asset, $staffId, $dueBack, $condition) {
            $asset = Asset::lockForUpdate()->find($asset->id);
            if ($asset->status !== 'available' || AssetAssignment::where('asset_id', $asset->id)->whereNull('returned_on')->exists()) {
                throw new HrException("{$asset->tag} is not available: it is {$asset->status}. Return or transfer it first.");
            }
            $a = AssetAssignment::create(['asset_id' => $asset->id, 'staff_id' => $staffId, 'assigned_on' => today(), 'due_back_on' => $dueBack,
                'condition_out' => $condition, 'receipt_code' => Numbering::next('RCPT'), 'assigned_by' => auth()->id()]);
            $asset->update(['status' => 'assigned']);
            Audit::log('asset.assigned', $asset, "{$asset->tag} assigned to staff #{$staffId} (receipt {$a->receipt_code})");

            return $a;
        });
    }

    public function returnAsset(Asset $asset, ?string $condition, bool $damaged = false): void
    {
        $a = AssetAssignment::where('asset_id', $asset->id)->whereNull('returned_on')->first();
        if (! $a) {
            throw new HrException('This asset is not assigned.');
        }
        DB::transaction(function () use ($asset, $a, $condition, $damaged) {
            $a->update(['returned_on' => today(), 'condition_in' => $condition]);
            $asset->update(['status' => $damaged ? 'maintenance' : 'available']);
            ExitTask::where('area', 'assets')->where('title', 'like', '%'.$asset->tag.'%')->where('status', 'pending')
                ->update(['status' => 'completed', 'completed_by' => auth()->id(), 'completed_at' => now()]);
            Audit::log('asset.returned', $asset, "{$asset->tag} returned".($condition ? " ({$condition})" : ''));
        });
    }

    public function transfer(Asset $asset, int $toStaffId): void
    {
        DB::transaction(function () use ($asset, $toStaffId) {
            $this->returnAsset($asset, 'Transferred');
            $this->assign($asset->fresh(), $toStaffId, null, 'Transferred');
        });
    }

    public function flagMissing(Asset $asset, string $note): void
    {
        $asset->update(['status' => 'missing', 'notes' => trim(($asset->notes ?? '')."\nMissing ".today()->format('d M Y').': '.$note)]);
        Audit::log('asset.missing', $asset, "{$asset->tag} flagged missing: {$note}");
    }

    // ---------- Offboarding ----------

    public function startExit(Person $p, array $data): ExitCase
    {
        if (ExitCase::where('staff_id', $p->id)->where('status', 'open')->exists()) {
            throw new HrException('An exit case is already open for this person.');
        }

        return DB::transaction(function () use ($p, $data) {
            $c = ExitCase::create(['code' => Numbering::next('EX'), 'staff_id' => $p->id, 'exit_type' => $data['exit_type'], 'notice_date' => $data['notice_date'] ?? today(),
                'last_day' => $data['last_day'], 'reason' => $data['reason'] ?? null, 'status' => 'open', 'created_by' => auth()->id()]);
            $tasks = [
                ['hr', 'Resignation / termination letter on file'], ['manager', 'Confirm project and work handover'],
                ['it', 'Revoke system and privileged access on the last day'], ['finance', 'Finance final dues check (salary, loans, advances)'],
                ['hr', 'Exit interview'],
            ];
            foreach (AssetAssignment::with('asset')->where('staff_id', $p->id)->whereNull('returned_on')->get() as $as) {
                $tasks[] = ['assets', 'Return '.$as->asset->name.' ('.$as->asset->tag.')'];
            }
            foreach ($tasks as [$area, $title]) {
                ExitTask::create(['exit_case_id' => $c->id, 'area' => $area, 'title' => $title, 'mandatory' => $area !== 'hr' || ! str_starts_with($title, 'Exit interview'), 'status' => 'pending']);
            }
            Audit::log('exit.started', $c, "Exit case {$c->code} for {$p->fullName()}, last day ".$c->last_day->format('d M Y'));

            return $c;
        });
    }

    public function completeExitTask(ExitTask $t): void
    {
        $t->update(['status' => 'completed', 'completed_by' => auth()->id(), 'completed_at' => now()]);
        Audit::log('exit.task', ExitCase::find($t->exit_case_id), "Clearance done: {$t->title}");
    }

    public function completeExit(ExitCase $c, ?string $exceptionNote): void
    {
        $open = $c->tasks()->where('mandatory', true)->where('status', '!=', 'completed')->count();
        if ($open && trim((string) $exceptionNote) === '') {
            throw new HrException("{$open} mandatory clearance(s) are open. Complete them or record an approved exception.");
        }
        if ($open && ! auth()->user()->hrCan('hr.payroll.approve')) {
            throw new HrException('Only an HR Manager can close an exit with open clearances.');
        }
        if (! $c->finance_verified && $c->final_settlement !== null && ! $exceptionNote) {
            throw new HrException('Finance has not verified the final settlement yet.');
        }
        DB::transaction(function () use ($c, $exceptionNote) {
            $c->update(['status' => 'completed', 'completed_at' => now(), 'exception_note' => $exceptionNote]);
            Person::whereKey($c->staff_id)->update(['status' => 'exited', 'engagement_end_date' => $c->last_day]);
            Audit::log('exit.completed', $c, "Exit {$c->code} completed".($exceptionNote ? " with exception: {$exceptionNote}" : ''));
        });
    }

    // ---------- Announcements ----------

    public function audience(Announcement $a)
    {
        $q = Person::active();

        return match ($a->audience) {
            'department' => $q->where('finance_department_id', $a->audience_value),
            'worker_type' => $q->where('worker_type', $a->audience_value),
            default => $q,
        };
    }

    public function publish(Announcement $a, ?string $at = null): void
    {
        $when = $at ? \Illuminate\Support\Carbon::parse($at) : now();
        $a->update(['status' => $when->isFuture() ? 'scheduled' : 'published', 'publish_at' => $when]);
        Audit::log('announcement.published', $a, 'Announcement '.($when->isFuture() ? 'scheduled' : 'published').": {$a->title}");
    }

    public function markRead(Announcement $a, Person $p, bool $ack): void
    {
        $r = AnnouncementRead::firstOrCreate(['announcement_id' => $a->id, 'staff_id' => $p->id], ['read_at' => now()]);
        if ($ack && ! $r->acknowledged_at) {
            $r->update(['acknowledged_at' => now()]);
        }
    }

    // ---------- Policies ----------

    public function publishVersion(PolicyVersion $v): void
    {
        DB::transaction(function () use ($v) {
            PolicyVersion::where('policy_id', $v->policy_id)->where('status', 'current')->update(['status' => 'superseded']);
            $v->update(['status' => $v->effective_on->isFuture() ? 'scheduled' : 'current', 'published_by' => auth()->id()]);
            Audit::log('policy.published', $v->policy, "Policy {$v->policy->code} v{$v->version} published (effective ".$v->effective_on->format('d M Y').')');
        });
    }

    public function acknowledge(PolicyVersion $v, Person $p): void
    {
        PolicyAck::firstOrCreate(['policy_version_id' => $v->id, 'staff_id' => $p->id], ['acknowledged_at' => now(), 'ip_address' => request()->ip()]);
        Audit::log('policy.acknowledged', $v->policy, "{$p->fullName()} acknowledged {$v->policy->code} v{$v->version}");
    }

    // ---------- Cases (restricted) ----------

    public function canSeeCase(User $u, HrCase $c): bool
    {
        return $u->isSuperAdmin() || ($u->hrCan('hr.cases') && (in_array($u->id, [(int) $c->owner_user_id, (int) $c->investigator_user_id, (int) $c->opened_by], true) || $u->hrCan('hr.settings')));
    }

    public function openCase(array $data): HrCase
    {
        $c = HrCase::create(['code' => Numbering::next('CASE'), 'category' => $data['category'], 'priority' => $data['priority'], 'subject_staff_id' => $data['subject_staff_id'] ?? null,
            'summary' => $data['summary'], 'owner_user_id' => $data['owner_user_id'] ?? auth()->id(), 'due_on' => $data['due_on'] ?? null, 'status' => 'open', 'opened_by' => auth()->id()]);
        Audit::log('case.opened', $c, "Case {$c->code} opened ({$c->category}, {$c->priority})");

        return $c;
    }

    public function addCaseNote(HrCase $c, string $note): void
    {
        CaseNote::create(['case_id' => $c->id, 'note' => $note, 'user_id' => auth()->id()]);
        Audit::log('case.note', $c, "Note added to {$c->code}");
    }

    // ---------- Requests & messages ----------

    public function request(Person $p, array $data): HrRequest
    {
        return DB::transaction(function () use ($p, $data) {
            $r = HrRequest::create(['code' => Numbering::next('REQ'), 'staff_id' => $p->id, 'type' => $data['type'], 'subject' => $data['subject'],
                'details' => $data['details'] ?? null, 'status' => 'pending', 'requested_by' => auth()->id()]);
            $this->approvals->submit('request', $r, ucfirst(str_replace('_', ' ', $r->type)).' · '.$p->fullName().' · '.$r->subject, $p->id);

            return $r;
        });
    }

    public function message(int $to, string $subject, string $body, ?string $link = null): Message
    {
        return Message::create(['from_user_id' => auth()->id(), 'to_user_id' => $to, 'subject' => $subject, 'body' => $body, 'link' => $link]);
    }
}
