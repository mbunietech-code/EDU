<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\Asset;
use App\Digital\Models\AuditLog;
use App\Digital\Models\Notification;
use App\Digital\Models\NotificationPref;
use App\Digital\Models\Task;
use App\Digital\Models\TaskComment;
use App\Digital\Services\Navigator;
use App\Digital\Services\NotificationService;
use App\Digital\Services\PostService;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\DmSettings;
use App\Digital\Support\Numbering;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class OpsController extends Controller
{
    // ---------- 11 Team & tasks ----------

    public function tasks(Request $request)
    {
        $u = $request->user();
        $scope = $request->input('scope', $u->dmCan('digital.team') ? 'team' : 'mine');
        $tasks = Task::with(['assignee', 'campaign'])->withCount('comments')
            ->when($scope === 'mine' || ! $u->dmCan('digital.team'), fn ($q) => $q->where(fn ($w) => $w->where('assignee_id', $u->id)->orWhere('created_by', $u->id)))
            ->when($request->input('campaign'), fn ($q, $c) => $q->where('campaign_id', $c))->orderByRaw('due_on IS NULL')->orderBy('due_on')->get();
        $workload = Task::whereIn('status', ['todo', 'doing', 'review'])->whereNotNull('assignee_id')->selectRaw('assignee_id, COUNT(*) n')->groupBy('assignee_id')->pluck('n', 'assignee_id');
        $open = $request->integer('open') ? Task::with(['comments.user', 'assignee', 'campaign', 'post'])->find($request->integer('open')) : null;

        return view('dm.tasks.index', compact('scope', 'tasks', 'workload', 'open') + ['team' => $this->teamOptions(), 'campaigns' => $this->campaignOptions()]);
    }

    public function storeTask(Request $request, NotificationService $notify)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'], 'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'priority' => ['required', 'in:low,normal,high'], 'due_on' => ['nullable', 'date'], 'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'checklist' => ['nullable', 'string', 'max:2000']]);
        $u = $request->user();
        if (! empty($data['assignee_id']) && (int) $data['assignee_id'] !== $u->id && ! $u->dmCan('digital.team')) {
            throw new DigitalException('Only the DMO assigns tasks to other people.');
        }
        $items = array_values(array_filter(array_map('trim', preg_split('/\r\n|\n/', (string) ($data['checklist'] ?? '')))));
        $t = Task::create(collect($data)->except('checklist')->all() + ['code' => Numbering::next('TSK'), 'status' => 'todo', 'created_by' => $u->id, 'assignee_id' => $data['assignee_id'] ?? $u->id,
            'checklist' => array_map(fn ($i) => ['text' => $i, 'done' => false], $items)]);
        if ($t->assignee_id !== $u->id) {
            $notify->notify($t->assignee_id, 'task', "New task: {$t->title}", route('dm.tasks.index', ['open' => $t->id]));
        }
        Audit::log('task.created', $t, "Task {$t->code}: {$t->title}");

        return $this->done('Task created.');
    }

    private function assertTaskAccess(Task $task): void
    {
        $u = auth()->user();
        abort_unless($u->dmCan('digital.team') || in_array($u->id, [(int) $task->assignee_id, (int) $task->created_by], true), 403, 'This task belongs to someone else.');
    }

    public function taskStatus(Request $request, Task $task)
    {
        $this->assertTaskAccess($task);
        $status = $request->validate(['status' => ['required', 'in:todo,doing,review,done']])['status'];
        if ($status === 'done' && collect($task->checklist ?? [])->contains('done', false)) {
            throw new DigitalException('Tick every checklist item before completing the task.');
        }
        $task->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : null]);
        Audit::log('task.status', $task, "Task {$task->code} → {$status}");

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->done('Task updated.');
    }

    public function taskComment(Request $request, Task $task)
    {
        $this->assertTaskAccess($task);
        TaskComment::create(['task_id' => $task->id, 'user_id' => $request->user()->id, 'body' => $request->validate(['body' => ['required', 'string', 'max:2000']])['body'], 'created_at' => now()]);

        return $this->done('Comment added.');
    }

    public function taskCheck(Request $request, Task $task)
    {
        $this->assertTaskAccess($task);
        $i = $request->integer('item');
        $list = $task->checklist ?? [];
        abort_unless(isset($list[$i]), 404);
        $list[$i]['done'] = ! $list[$i]['done'];
        $task->update(['checklist' => $list]);

        return back();
    }

    // ---------- 14 Brand & digital assets ----------

    public function assets(Request $request)
    {
        $folder = $request->input('folder');
        $archived = $request->boolean('archived');
        $assets = Asset::with('owner')->where('status', $archived ? 'archived' : 'active')->when($folder, fn ($q, $f) => $q->where('folder', $f))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('tags', 'like', "%$s%")->orWhere('code', 'like', "%$s%")))
            ->when($request->input('kind'), fn ($q, $k) => $q->where('kind', $k))->latest('id')->paginate(24)->withQueryString();
        $folders = Asset::where('status', 'active')->selectRaw('folder, COUNT(*) n')->groupBy('folder')->orderBy('folder')->pluck('n', 'folder');
        $expiring = Asset::where('status', 'active')->whereNotNull('license_expires_on')->whereDate('license_expires_on', '<=', today()->addDays(30))->count();

        return view('dm.assets.index', compact('assets', 'folders', 'folder', 'archived', 'expiring'));
    }

    private function storeFile($file): array
    {
        $path = $file->storeAs('digital/assets', bin2hex(random_bytes(16)).'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'), 'local');

        return ['path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
    }

    private const FILE_RULE = ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,gif,svg,mp4,mov,pdf,ai,psd,zip,docx,pptx'];

    public function storeAsset(Request $request)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'folder' => ['required', 'string', 'max:60'], 'kind' => ['required', 'in:image,video,logo,template,guideline,document'],
            'tags' => ['nullable', 'string', 'max:300'], 'usage_rights' => ['required', 'string', 'max:255'], 'license_expires_on' => ['nullable', 'date'], 'file' => self::FILE_RULE]);
        $a = Asset::create(collect($data)->except(['file', 'tags'])->all() + $this->storeFile($request->file('file')) + ['code' => Numbering::next('AST'), 'owner_user_id' => $request->user()->id,
            'tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? ''))))), 'status' => 'active', 'version' => 1]);
        Audit::log('asset.uploaded', $a, "Asset {$a->code}: {$a->title}");

        return $this->done('Uploaded.');
    }

    /** New version: the old file is kept (archived) and linked (p.07 "version every asset"). */
    public function assetVersion(Request $request, Asset $asset)
    {
        $request->validate(['file' => self::FILE_RULE]);
        $new = DB::transaction(function () use ($request, $asset) {
            $asset->update(['status' => 'archived']);

            return Asset::create($asset->only(['folder', 'title', 'kind', 'tags', 'usage_rights', 'license_expires_on']) + $this->storeFile($request->file('file'))
                + ['code' => Numbering::next('AST'), 'owner_user_id' => $request->user()->id, 'version' => $asset->version + 1, 'previous_id' => $asset->id, 'status' => 'active']);
        });
        Audit::log('asset.version', $new, "Asset {$new->code} v{$new->version} replaces {$asset->code}");

        return $this->done('New version uploaded; the previous one stays in the archive.');
    }

    public function assetTags(Request $request, Asset $asset)
    {
        $data = $request->validate(['tags' => ['nullable', 'string', 'max:300'], 'usage_rights' => ['required', 'string', 'max:255'], 'license_expires_on' => ['nullable', 'date']]);
        $asset->update(['tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? ''))))), 'usage_rights' => $data['usage_rights'], 'license_expires_on' => $data['license_expires_on'] ?? null]);
        Audit::log('asset.tagged', $asset, "Asset {$asset->code} details updated");

        return $this->done('Saved.');
    }

    public function archiveAsset(Asset $asset)
    {
        $asset->update(['status' => $asset->status === 'archived' ? 'active' : 'archived']);
        Audit::log('asset.'.$asset->status, $asset, "Asset {$asset->code} {$asset->status}");

        return $this->done($asset->status === 'archived' ? 'Archived (not deleted).' : 'Restored.');
    }

    public function assetFile(Request $request, Asset $asset)
    {
        abort_unless($asset->path && Storage::disk('local')->exists($asset->path), 404);
        if ($request->boolean('download')) {
            Audit::log('asset.downloaded', $asset, "Asset {$asset->code} downloaded");

            return Storage::disk('local')->download($asset->path, $asset->original_name ?? $asset->code);
        }
        abort_unless(str_starts_with((string) $asset->mime, 'image/') && $asset->mime !== 'image/svg+xml', 404);

        return response()->file(Storage::disk('local')->path($asset->path), ['Content-Type' => $asset->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---------- 15 Notifications & activity ----------

    public function notifications(Request $request, PostService $posts)
    {
        $posts->processDue();
        $u = $request->user();
        $tab = $request->input('tab', 'alerts');

        return view('dm.notifications', [
            'tab' => $tab,
            'items' => Notification::where('user_id', $u->id)->when($tab === 'failures', fn ($q) => $q->where('type', 'publish_failure'))->latest('id')->paginate(25)->withQueryString(),
            'activity' => $tab === 'activity' ? AuditLog::when(! $u->dmCan('digital.settings'), fn ($q) => $q->where('user_id', $u->id))->latest('id')->paginate(30)->withQueryString() : null,
            'prefs' => NotificationPref::where('user_id', $u->id)->pluck('enabled', 'type'),
        ]);
    }

    public function openNotification(int $id)
    {
        $n = Notification::where('user_id', auth()->id())->findOrFail($id);
        $n->update(['read_at' => $n->read_at ?? now()]);
        Navigator::forget();

        return redirect($n->link ?: route('dm.notifications'));
    }

    public function readAll()
    {
        Notification::where('user_id', auth()->id())->whereNull('read_at')->update(['read_at' => now()]);

        return $this->done('All marked as read.');
    }

    public function prefs(Request $request)
    {
        $on = (array) $request->input('types', []);
        foreach (array_keys(NotificationService::TYPES) as $type) {
            NotificationPref::updateOrCreate(['user_id' => $request->user()->id, 'type' => $type], ['enabled' => in_array($type, $on, true)]);
        }

        return $this->done('Preferences saved. Critical failures are always shown.');
    }

    // ---------- 16 Settings ----------

    public function settings(Request $request)
    {
        $tab = $request->input('tab', 'roles');

        return view('dm.settings.index', [
            'tab' => $tab, 'settings' => DmSettings::all(), 'financeConfigured' => (bool) config('services.finance.key'),
            'users' => $tab === 'roles' ? User::when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))->orderBy('name')->paginate(20)->withQueryString() : null,
            'logs' => $tab === 'audit' ? AuditLog::latest('id')->when($request->input('q'), fn ($q, $s) => $q->where('summary', 'like', "%$s%"))->paginate(25)->withQueryString() : null,
            'broken' => $tab === 'audit' && $request->boolean('verify') ? (Audit::verifyChain() ?? 0) : null,
            'channels' => \App\Digital\Models\Channel::orderBy('platform')->get(),
        ]);
    }

    public function saveRules(Request $request)
    {
        $data = $request->validate(['allow_self_approval' => ['required', 'in:0,1'], 'schedule_gap_minutes' => ['required', 'integer', 'min:0', 'max:720'],
            'publish_grace_minutes' => ['required', 'integer', 'min:5', 'max:1440'], 'lead_retention_months' => ['required', 'integer', 'min:1', 'max:120'],
            'community_sla_hours' => ['required', 'integer', 'min:1', 'max:168']]);
        $before = DmSettings::all();
        foreach ($data as $k => $v) {
            DmSettings::set($k, (string) $v);
        }
        Audit::log('settings.rules', null, 'Publishing and data rules changed', ['before' => array_intersect_key($before, $data)]);

        return $this->done('Rules saved.');
    }

    /** "Invite officer" = give an existing main-site account a Digital role. Ends their sessions; audited. */
    public function role(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', 'in:none,dmo,digital_officer,marketing_viewer']]);
        abort_if($user->isSuperAdmin(), 403, 'Super admins are managed on the main site.');
        abort_if($user->id === $request->user()->id, 403, 'You cannot change your own role.');
        abort_if($user->is_admin && $user->permissions === null, 403, 'This admin has all permissions. Give them a restricted permission list on the Team screen first.');
        abort_if($data['role'] === 'dmo' && ! $request->user()->dmCan('digital.settings'), 403);
        $keep = array_values(array_filter($user->permissionKeys(), fn ($k) => ! str_starts_with($k, 'digital.')));
        $new = $data['role'] === 'none' ? $keep : array_values(array_unique(array_merge($keep, config("digital.roles.{$data['role']}.permissions"))));
        $before = $user->dmRoleLabel();
        $user->forceFill(['permissions' => $new])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::log('settings.role', $user, "Digital role for {$user->name}: {$before} → ".$user->fresh()->dmRoleLabel().' (sessions ended)');

        return $this->done('Role updated and the user\'s sessions were signed out.');
    }

    public function financeTest()
    {
        if (! config('services.finance.key')) {
            return back()->with('error', 'FINANCE_API_KEY is not set in .env.');
        }
        try {
            $r = Http::timeout(8)->acceptJson()->withHeaders(['X-Finance-Key' => config('services.finance.key')])->get(rtrim(config('services.finance.url'), '/').'/ping');
        } catch (\Throwable) {
            return back()->with('error', 'Finance system not reachable at '.config('services.finance.url'));
        }

        return $r->successful() ? $this->done('Connected to Finance as '.$r->json('system').' with scopes: '.implode(', ', (array) $r->json('scopes')).'.') : back()->with('error', 'Finance answered HTTP '.$r->status().'.');
    }

    public function exportAudit()
    {
        $rows = [['ID', 'Time', 'User', 'Event', 'Summary', 'Hash']];
        foreach (AuditLog::orderBy('id')->get() as $l) {
            $rows[] = [$l->id, $l->created_at?->format('Y-m-d H:i:s'), $l->user_name, $l->event, $l->summary, $l->hash];
        }

        return $this->csv('digital-audit-'.today()->toDateString().'.csv', $rows);
    }
}
