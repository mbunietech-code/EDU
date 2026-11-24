<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\Approval;
use App\Digital\Models\Asset;
use App\Digital\Models\Channel;
use App\Digital\Models\ContentItem;
use App\Digital\Models\ContentVersion;
use App\Digital\Models\Event;
use App\Digital\Models\Post;
use App\Digital\Services\ApprovalService;
use App\Digital\Services\PostService;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\DmSettings;
use App\Digital\Support\Numbering;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContentController extends Controller
{
    // ---------- 02 Social media accounts ----------

    public function channels()
    {
        $channels = Channel::with('owner')->orderBy('platform')->get();
        $latest = \App\Digital\Models\Metric::selectRaw('channel_id, MAX(date) d, COALESCE(SUM(engagements),0) eng')->where('date', '>=', today()->subDays(29))->groupBy('channel_id')->get()->keyBy('channel_id');

        return view('dm.channels.index', ['channels' => $channels, 'latest' => $latest, 'users' => $this->teamOptions()]);
    }

    /** Records an account. Never stores a social password; live OAuth needs approved platform apps (p.05). */
    public function saveChannel(Request $request, ?Channel $channel = null)
    {
        $data = $request->validate(['platform' => ['required', Rule::in(array_keys(config('digital.platforms')))], 'name' => ['required', 'string', 'max:120'],
            'handle' => ['nullable', 'string', 'max:120'], 'profile_url' => ['nullable', 'url', 'max:255'], 'followers' => ['nullable', 'integer', 'min:0'],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'], 'connection_note' => ['nullable', 'string', 'max:1000']]);
        if (preg_match('/pass(word)?\s*[:=]/i', (string) ($data['connection_note'] ?? ''))) {
            throw new DigitalException('Do not store passwords here. Use the platform\'s own sign-in or Business Manager access.');
        }
        $isNew = ! $channel;
        $channel ??= new Channel(['status' => 'manual']);
        $channel->fill($data + ['followers' => $data['followers'] ?? 0])->save();
        Audit::log($isNew ? 'channel.added' : 'channel.updated', $channel, 'Account '.dm_platform($channel->platform).' · '.$channel->name);

        return $this->done($isNew ? 'Account recorded. Live connection needs the platform\'s official API approval.' : 'Account updated.');
    }

    public function channelStatus(Request $request, Channel $channel)
    {
        $action = $request->validate(['action' => ['required', 'in:reconnect,disconnect,synced']])['action'];
        $channel->update(match ($action) {
            'reconnect' => ['status' => 'needs_reconnect'],
            'disconnect' => ['status' => 'disconnected'],
            'synced' => ['status' => 'manual', 'last_sync_at' => now()],
        });
        Audit::log('channel.'.$action, $channel, dm_platform($channel->platform).' · '.$channel->name.': '.$action);

        return $this->done(['reconnect' => 'Marked as needing reconnection.', 'disconnect' => 'Account disconnected.', 'synced' => 'Marked as checked now.'][$action]);
    }

    public function channelAccess(Request $request, Channel $channel)
    {
        $ids = array_values(array_map('intval', $request->validate(['user_ids' => ['nullable', 'array'], 'user_ids.*' => ['integer', 'exists:users,id']])['user_ids'] ?? []));
        $channel->update(['access_user_ids' => $ids]);
        Audit::log('channel.access', $channel, 'Access list changed for '.$channel->name.' ('.count($ids).' people)');

        return $this->done('Access saved.');
    }

    // ---------- 03 Content calendar ----------

    public function calendar(Request $request, PostService $svc)
    {
        $svc->processDue();
        $view = $request->input('view') === 'week' ? 'week' : 'month';
        $anchor = $request->date('date') ?? today();
        [$start, $end] = $view === 'week' ? [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()] : [$anchor->copy()->startOfMonth()->startOfWeek(), $anchor->copy()->endOfMonth()->endOfWeek()];
        $posts = Post::whereNotNull('scheduled_at')->whereBetween('scheduled_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])->where('status', '!=', 'archived')
            ->when($request->input('channel'), fn ($q, $c) => $q->where(fn ($w) => $w->where('channel_ids', 'like', '%['.$c.']%')->orWhere('channel_ids', 'like', '%['.$c.',%')->orWhere('channel_ids', 'like', '%,'.$c.',%')->orWhere('channel_ids', 'like', '%,'.$c.']%')))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))->orderBy('scheduled_at')->get();
        $events = Event::whereBetween('date', [$start, $end])->get();
        $queue = Post::whereIn('status', ['approved', 'scheduled', 'failed'])->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->take(12)->get();

        return view('dm.calendar', compact('view', 'anchor', 'start', 'end', 'posts', 'events', 'queue') + ['channels' => Channel::all()->keyBy('id'), 'channelOptions' => $this->channelOptions(), 'campaigns' => $this->campaignOptions()]);
    }

    public function storeEvent(Request $request)
    {
        $e = Event::create($request->validate(['title' => ['required', 'string', 'max:200'], 'kind' => ['required', 'in:holiday,milestone,launch'], 'date' => ['required', 'date'], 'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id']]));
        Audit::log('calendar.event', $e, 'Calendar item: '.$e->title);

        return $this->done('Added to the calendar.');
    }

    public function ics()
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//MbunieHub//Digital Marketing//EN', 'X-WR-TIMEZONE:Africa/Dar_es_Salaam'];
        foreach (Post::whereIn('status', ['scheduled', 'published'])->whereNotNull('scheduled_at')->where('scheduled_at', '>=', today()->subDays(30))->get() as $p) {
            $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:post-'.$p->id.'@mbuniehub', 'DTSTART;TZID=Africa/Dar_es_Salaam:'.$p->scheduled_at->format('Ymd\THis'),
                'SUMMARY:'.str_replace([',', ';', "\n"], ['\,', '\;', ' '], $p->code.' '.$p->title), 'END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="digital-calendar.ics"']);
    }

    // ---------- 04 Content studio ----------

    public function studio(Request $request)
    {
        $kind = $request->input('kind', 'brief');
        $items = ContentItem::with(['owner', 'campaign'])->where('kind', $kind)->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('body', 'like', "%$s%")))
            ->where('status', '!=', 'archived')->latest('updated_at')->paginate(18)->withQueryString();

        return view('dm.studio.index', ['kind' => $kind, 'items' => $items, 'campaigns' => $this->campaignOptions(), 'assets' => Asset::where('status', 'active')->latest('id')->take(8)->get(),
            'counts' => ContentItem::where('status', '!=', 'archived')->selectRaw('kind, COUNT(*) n')->groupBy('kind')->pluck('n', 'kind')]);
    }

    public function showContent(ContentItem $item)
    {
        return view('dm.studio.show', ['item' => $item->load(['versions.user', 'owner', 'campaign']), 'campaigns' => $this->campaignOptions()]);
    }

    public function saveContent(Request $request, ?ContentItem $item = null)
    {
        $data = $request->validate(['kind' => ['required', 'in:brief,caption,hashtags,template'], 'title' => ['required', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:20000'],
            'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'platform' => ['nullable', Rule::in(array_keys(config('digital.platforms')))]]);

        $item = DB::transaction(function () use ($data, $item) {
            $isNew = ! $item;
            $changed = $item && ($item->body !== ($data['body'] ?? null) || $item->title !== $data['title']);
            $item ??= new ContentItem(['code' => Numbering::next('CNT'), 'owner_user_id' => auth()->id(), 'status' => 'draft', 'version' => 1]);
            $item->fill($data);
            if ($changed) {
                $item->version++;
                $item->status = 'draft';
            }
            $item->save();
            if ($isNew || $changed) {
                ContentVersion::create(['content_item_id' => $item->id, 'version' => $item->version, 'title' => $item->title, 'body' => $item->body, 'user_id' => auth()->id(), 'created_at' => now()]);
            }
            Audit::log($isNew ? 'content.created' : 'content.updated', $item, 'Content '.$item->code.' v'.$item->version);

            return $item;
        });

        return $this->done('Draft saved (version '.$item->version.').', route('dm.studio.show', $item));
    }

    public function submitContent(ContentItem $item, ApprovalService $approvals)
    {
        if ($item->status !== 'draft') {
            throw new DigitalException('Only drafts can be sent for review.');
        }
        DB::transaction(function () use ($item, $approvals) {
            $item->update(['status' => 'in_review']);
            $approvals->submit('content', $item, "{$item->code} · {$item->title}");
        });

        return $this->done('Sent for review.');
    }

    // ---------- 05 Post management ----------

    public function posts(Request $request, PostService $svc)
    {
        $svc->processDue();
        $tab = $request->input('tab', 'all');
        $posts = Post::with(['campaign', 'creator'])->when($tab !== 'all', fn ($q) => $q->where('status', $tab))->where('status', $tab === 'archived' ? '=' : '!=', 'archived')
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('caption', 'like', "%$s%")->orWhere('code', 'like', "%$s%")))
            ->when($request->input('campaign'), fn ($q, $c) => $q->where('campaign_id', $c))->latest('updated_at')->paginate(20)->withQueryString();
        $counts = Post::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return view('dm.posts.index', ['tab' => $tab, 'posts' => $posts, 'counts' => $counts, 'channels' => Channel::all()->keyBy('id'), 'campaigns' => $this->campaignOptions(false)]);
    }

    public function createPost(Request $request)
    {
        $from = $request->integer('content') ? ContentItem::find($request->integer('content')) : null;

        return view('dm.posts.form', ['post' => new Post(['title' => $from?->title, 'caption' => $from?->kind === 'caption' ? $from->body : null, 'campaign_id' => $request->integer('campaign') ?: $from?->campaign_id,
            'scheduled_at' => $request->date('date')?->setTime(10, 0)]), 'channels' => Channel::orderBy('platform')->get(), 'campaigns' => $this->campaignOptions(),
            'assets' => Asset::where('status', 'active')->latest('id')->get(), 'hashtagSets' => ContentItem::where('kind', 'hashtags')->where('status', '!=', 'archived')->get()]);
    }

    public function editPost(Post $post)
    {
        abort_if(in_array($post->status, ['published', 'archived'], true), 403, 'Published posts cannot be edited.');

        return view('dm.posts.form', ['post' => $post, 'channels' => Channel::orderBy('platform')->get(), 'campaigns' => $this->campaignOptions(),
            'assets' => Asset::where('status', 'active')->latest('id')->get(), 'hashtagSets' => ContentItem::where('kind', 'hashtags')->where('status', '!=', 'archived')->get()]);
    }

    private function postRules(): array
    {
        return ['title' => ['required', 'string', 'max:200'], 'caption' => ['nullable', 'string', 'max:63206'], 'hashtags' => ['nullable', 'string', 'max:500'],
            'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'asset_id' => ['nullable', 'integer', 'exists:dm_assets,id'],
            'channel_ids' => ['required', 'array', 'min:1'], 'channel_ids.*' => ['integer', 'exists:dm_channels,id'], 'scheduled_at' => ['nullable', 'date']];
    }

    public function storePost(Request $request, PostService $svc)
    {
        $post = $svc->save($request->validate($this->postRules()));
        if ($request->input('after') === 'submit') {
            $svc->submit($post);

            return $this->done('Post saved and sent for review.', route('dm.posts.show', $post));
        }

        return $this->done('Draft saved.', route('dm.posts.show', $post));
    }

    public function updatePost(Request $request, Post $post, PostService $svc)
    {
        $svc->save($request->validate($this->postRules()), $post);
        if ($request->input('after') === 'submit') {
            $svc->submit($post->fresh());
        }

        return $this->done($post->fresh()->status === 'draft' && $post->wasChanged('version') ? 'Saved. The text changed, so it needs approval again.' : 'Saved.', route('dm.posts.show', $post));
    }

    public function showPost(Post $post, PostService $svc)
    {
        $post->load(['versions.user', 'campaign', 'asset', 'creator', 'approver', 'metrics']);
        $history = Approval::with(['requester', 'decider'])->where('approvable_type', 'post')->where('approvable_id', $post->id)->latest('id')->get();
        $timeline = \App\Digital\Models\AuditLog::where('subject_type', 'post')->where('subject_id', $post->id)->orderBy('id')->get();

        return view('dm.posts.show', ['post' => $post, 'checklist' => $svc->checklist($post), 'channels' => Channel::whereIn('id', $post->channel_ids ?? [])->get(),
            'history' => $history, 'timeline' => $timeline, 'pending' => $history->firstWhere('status', 'pending')]);
    }

    public function submitPost(Post $post, PostService $svc)
    {
        $svc->submit($post);

        return $this->done('Sent for review.');
    }

    public function duplicatePost(Post $post, PostService $svc)
    {
        $copy = $svc->duplicate($post);

        return $this->done('Copy created as a draft.', route('dm.posts.edit', $copy));
    }

    public function schedulePost(Request $request, Post $post, PostService $svc)
    {
        $svc->schedule($post, $request->validate(['scheduled_at' => ['required', 'date']])['scheduled_at']);

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->done('Scheduled for '.$post->fresh()->scheduled_at->format('d M Y H:i').' (Africa/Dar_es_Salaam).');
    }

    public function publishPost(Request $request, Post $post, PostService $svc)
    {
        $svc->publish($post, $request->validate(['published_url' => ['required', 'url', 'max:255']])['published_url']);

        return $this->done('Recorded as published.');
    }

    public function failPost(Request $request, Post $post, PostService $svc)
    {
        $svc->markFailed($post, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return $this->done('Marked as failed. It stays in the Failed queue until it is retried or archived.');
    }

    public function archivePost(Post $post)
    {
        abort_if($post->status === 'published', 403, 'Published posts stay in history.');
        $post->update(['status' => 'archived']);
        Audit::log('post.archived', $post, "{$post->code} archived");

        return $this->done('Archived.');
    }

    // ---------- 12 Approvals ----------

    public function approvals(Request $request, ApprovalService $svc)
    {
        $u = $request->user();
        $tab = $request->input('tab', 'pending');
        $inbox = $svc->inbox($u);
        $docs = $inbox->mapWithKeys(fn ($a) => [$a->id => rescue(fn () => $svc->document($a), null, false)]);
        $mine = Approval::with('decider')->where('requested_by', $u->id)->latest('id')->take(40)->get();
        $history = $tab === 'history' ? Approval::with(['requester', 'decider'])->where('status', '!=', 'pending')->latest('decided_at')->paginate(25)->withQueryString() : null;

        return view('dm.approvals.index', compact('tab', 'inbox', 'docs', 'mine', 'history') + ['channels' => Channel::all()->keyBy('id'), 'selfAllowed' => DmSettings::get('allow_self_approval') === '1',
            'checks' => $inbox->mapWithKeys(fn ($a) => [$a->id => $svc->check($u, $a)])]);
    }

    public function decide(Request $request, Approval $approval, ApprovalService $svc)
    {
        $data = $request->validate(['action' => ['required', 'in:approve,changes,reject'], 'comment' => ['nullable', 'string', 'max:1000'], 'publish_url' => ['nullable', 'url', 'max:255']]);
        $svc->decide($approval, $data['action'], $data['comment'] ?? null);
        // "Approve & publish" for a post that is already live on the platform (p.15 actions).
        if ($data['action'] === 'approve' && $approval->approvable_type === 'post' && ! empty($data['publish_url'])) {
            app(PostService::class)->publish(Post::findOrFail($approval->approvable_id), $data['publish_url']);
        }

        return $this->done($approval->title.': '.['approve' => 'approved', 'changes' => 'changes requested', 'reject' => 'rejected'][$data['action']].'.');
    }
}
