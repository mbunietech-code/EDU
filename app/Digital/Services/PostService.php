<?php

namespace App\Digital\Services;

use App\Digital\Models\Channel;
use App\Digital\Models\Post;
use App\Digital\Models\PostVersion;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\DmSettings;
use App\Digital\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Publishing lifecycle (p.02): Draft → Review → Approved → Scheduled → Published → Measured.
 * No social API is connected in this build, so "Publish" records a post the DMO placed on the
 * platform (with its link); overdue scheduled posts become Failed with an alert, never silently lost.
 */
class PostService
{
    private const VISUAL = ['instagram', 'tiktok', 'youtube'];

    public function __construct(private ApprovalService $approvals, private NotificationService $notify)
    {
    }

    public function save(array $data, ?Post $post = null): Post
    {
        $channels = array_values(array_unique(array_map('intval', $data['channel_ids'] ?? [])));
        if (! $channels) {
            throw new DigitalException('Choose at least one channel.');
        }

        return DB::transaction(function () use ($data, $post, $channels) {
            $isNew = ! $post;
            $post ??= new Post(['code' => Numbering::next('POST'), 'status' => 'draft', 'created_by' => auth()->id(), 'version' => 1]);
            if (in_array($post->status, ['published', 'archived'], true)) {
                throw new DigitalException('Published posts cannot be edited. Duplicate it instead.');
            }
            $textChanged = $post->exists && ($post->caption !== ($data['caption'] ?? null) || $post->hashtags !== ($data['hashtags'] ?? null));
            $post->fill([
                'title' => $data['title'], 'caption' => $data['caption'] ?? null, 'hashtags' => $data['hashtags'] ?? null, 'campaign_id' => $data['campaign_id'] ?? null,
                'asset_id' => $data['asset_id'] ?? null, 'channel_ids' => $channels,
                'scheduled_at' => ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at'], config('app.timezone')) : $post->scheduled_at,
            ]);
            if ($textChanged) {
                $post->version++;
                if (in_array($post->status, ['approved', 'scheduled', 'failed'], true)) {
                    $post->status = 'draft';   // changed after approval: needs review again
                    $post->approved_by = null;
                    $post->approved_at = null;
                }
            }
            $post->save();
            if ($isNew || $textChanged) {
                PostVersion::create(['post_id' => $post->id, 'version' => $post->version, 'caption' => $post->caption, 'hashtags' => $post->hashtags,
                    'note' => $isNew ? 'Created' : 'Edited', 'user_id' => auth()->id(), 'created_at' => now()]);
            }
            Audit::log($isNew ? 'post.created' : 'post.updated', $post, ($isNew ? 'Post created: ' : 'Post updated: ').$post->title.($textChanged ? " (v{$post->version})" : ''));

            return $post;
        });
    }

    /** @return array<string, bool> publishing checklist (p.08) */
    public function checklist(Post $post): array
    {
        $platforms = Channel::whereIn('id', $post->channel_ids ?? [])->pluck('platform');
        $limit = $platforms->map(fn ($p) => config("digital.caption_limits.$p", 5000))->min() ?? 5000;
        $text = trim(($post->caption ?? '').' '.($post->hashtags ?? ''));

        return [
            'Caption written' => trim((string) $post->caption) !== '',
            'Within the shortest channel limit ('.$limit.' characters)' => mb_strlen($text) <= $limit,
            'Channel chosen' => $platforms->isNotEmpty(),
            'Media attached where the channel needs it' => $post->asset_id || $platforms->intersect(self::VISUAL)->isEmpty(),
            'Approved' => in_array($post->status, ['approved', 'scheduled', 'published', 'failed'], true),
            'Time set (Africa/Dar_es_Salaam)' => (bool) $post->scheduled_at,
        ];
    }

    public function submit(Post $post): void
    {
        if (! in_array($post->status, ['draft', 'changes_requested'], true)) {
            throw new DigitalException('Only drafts can be sent for review.');
        }
        $missing = collect($this->checklist($post))->except(['Approved', 'Time set (Africa/Dar_es_Salaam)'])->filter(fn ($ok) => ! $ok)->keys();
        if ($missing->isNotEmpty()) {
            throw new DigitalException('Before review: '.$missing->implode('; ').'.');
        }
        DB::transaction(function () use ($post) {
            $post->update(['status' => 'in_review']);
            $this->approvals->submit('post', $post, "{$post->code} · {$post->title}");
        });
    }

    /** Conflicting posts on any of the same channels within the configured gap. */
    public function conflicts(Post $post, Carbon $at)
    {
        $gap = DmSettings::int('schedule_gap_minutes');

        return Post::where('id', '!=', $post->id)->whereIn('status', ['scheduled', 'published'])
            ->whereBetween('scheduled_at', [$at->copy()->subMinutes($gap), $at->copy()->addMinutes($gap)])->get()
            ->filter(fn ($p) => array_intersect($p->channel_ids ?? [], $post->channel_ids ?? []));
    }

    public function schedule(Post $post, string $at): void
    {
        $this->assertPublisher();
        if (! in_array($post->status, ['approved', 'scheduled', 'failed'], true)) {
            throw new DigitalException('Only approved posts can be scheduled.');
        }
        $when = Carbon::parse($at, config('app.timezone'));
        if ($when->lte(now())) {
            throw new DigitalException('Choose a time in the future (Africa/Dar_es_Salaam).');
        }
        if (($clash = $this->conflicts($post, $when))->isNotEmpty()) {
            throw new DigitalException('Conflict: '.$clash->first()->code.' is on the same channel at '.$clash->first()->scheduled_at->format('d M H:i').'. Keep '.DmSettings::get('schedule_gap_minutes').' minutes apart.');
        }
        $retry = $post->status === 'failed';
        $post->update(['status' => 'scheduled', 'scheduled_at' => $when, 'failure_reason' => null, 'attempts' => $post->attempts + ($retry ? 1 : 0)]);
        Audit::log($retry ? 'post.retried' : 'post.scheduled', $post, "{$post->code} scheduled for ".$when->format('d M Y H:i'));
    }

    /** Records that the post went live (placed on the platform by hand until APIs are approved). */
    public function publish(Post $post, string $url): void
    {
        $this->assertPublisher();
        if (! in_array($post->status, ['approved', 'scheduled', 'failed'], true)) {
            throw new DigitalException('Only approved posts can be published. Officers cannot publish without DMO approval.');
        }
        $post->update(['status' => 'published', 'published_at' => now(), 'published_url' => $url, 'failure_reason' => null]);
        Audit::log('post.published', $post, "{$post->code} published: {$url}");
    }

    public function markFailed(Post $post, string $reason): void
    {
        $post->update(['status' => 'failed', 'failure_reason' => $reason]);
        Audit::log('post.failed', $post, "{$post->code} failed: {$reason}");
        $this->notify->notify($this->notify->holders('digital.publish'), 'publish_failure', "Not published: {$post->code} · {$post->title}", route('dm.posts.show', $post), 'critical', $reason);
    }

    /** Scheduled posts past their time + grace become Failed with a critical alert (no silent loss). */
    public function processDue(): int
    {
        $limit = now()->subMinutes(DmSettings::int('publish_grace_minutes'));
        $n = 0;
        foreach (Post::where('status', 'scheduled')->where('scheduled_at', '<', $limit)->get() as $p) {
            $this->markFailed($p, 'Scheduled time passed and no publishing API is connected. Publish it by hand and record the link, or reschedule.');
            $n++;
        }

        return $n;
    }

    public function duplicate(Post $post): Post
    {
        $copy = $this->save(['title' => $post->title.' (copy)', 'caption' => $post->caption, 'hashtags' => $post->hashtags, 'campaign_id' => $post->campaign_id,
            'asset_id' => $post->asset_id, 'channel_ids' => $post->channel_ids]);
        $copy->update(['scheduled_at' => null]);

        return $copy;
    }

    private function assertPublisher(): void
    {
        if (! auth()->user()?->dmCan('digital.publish')) {
            throw new DigitalException('Only the DMO can schedule or publish.');
        }
    }
}
