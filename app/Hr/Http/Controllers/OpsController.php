<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Announcement;
use App\Hr\Models\Approval;
use App\Hr\Models\Asset;
use App\Hr\Models\AssetAssignment;
use App\Hr\Models\Delegation;
use App\Hr\Models\ExitCase;
use App\Hr\Models\ExitTask;
use App\Hr\Models\Person;
use App\Hr\Services\ApprovalService;
use App\Hr\Services\OperationsService;
use App\Hr\Support\Audit;
use App\Hr\Support\Numbering;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class OpsController extends Controller
{
    public function approvals(Request $request, ApprovalService $svc)
    {
        $u = $request->user();
        $tab = $request->input('tab', 'inbox');
        $type = $request->input('type');
        $inbox = $svc->inbox($u)->when($type, fn ($c) => $c->where('approvable_type', $type))->values();
        $mine = Approval::with(['decider', 'assignee'])->where(fn ($q) => $q->where('requested_by', $u->id)->orWhere('subject_staff_id', $u->person?->id ?? 0))->latest('id')->take(40)->get();
        $history = $tab === 'history' ? Approval::with(['requester', 'decider', 'subject'])->whereNotIn('status', ['pending'])
            ->when(! $u->hrCan('hr.people.view'), fn ($q) => $q->where(fn ($w) => $w->where('decided_by', $u->id)->orWhere('requested_by', $u->id)))->latest('decided_at')->paginate(25)->withQueryString() : null;
        $delegations = Delegation::with(['fromUser', 'toUser'])->where(fn ($q) => $q->where('from_user_id', $u->id)->orWhere('to_user_id', $u->id))->latest('id')->get();
        $stats = ['pending' => $inbox->count(), 'today' => Approval::whereDate('decided_at', today())->count(), 'info' => Approval::where('status', 'info_requested')->where('requested_by', $u->id)->count()];

        // What a person wants changed, so the approver sees it before deciding.
        $profile = app(\App\Hr\Services\ProfileChangeService::class);
        $diffs = $inbox->where('approvable_type', $profile::TYPE)
            ->mapWithKeys(fn ($a) => [$a->id => $profile->diff(\App\Hr\Models\HrRequest::findOrFail($a->approvable_id))])->all();

        return view('hr.approvals.index', compact('tab', 'inbox', 'mine', 'history', 'delegations', 'stats', 'type', 'diffs') + [
            'users' => User::where('id', '!=', $u->id)->get()->filter->hasHrAccess()->pluck('name', 'id')->all(),
            'types' => collect(ApprovalService::TYPES)->map(fn ($t) => $t[1])->all(),
        ]);
    }

    public function decide(Request $request, Approval $approval, ApprovalService $svc)
    {
        $data = $request->validate(['action' => ['required', 'in:approve,reject,info'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $svc->decide($approval, $data['action'], $data['comment'] ?? null);
        Cache::forget('hr.badges.'.$request->user()->id);

        return $this->done($approval->title.': '.['approve' => 'approved', 'reject' => 'rejected', 'info' => 'more information requested'][$data['action']].'.');
    }

    public function resubmit(Request $request, Approval $approval, ApprovalService $svc)
    {
        abort_unless((int) $approval->requested_by === (int) $request->user()->id, 403);
        $svc->resubmit($approval);

        return $this->done('Sent back to the approver.');
    }

    public function storeRequest(Request $request, OperationsService $ops)
    {
        $r = $ops->request($this->me(), $request->validate(['type' => ['required', 'in:contract_change,asset_issue,letter,training,other'], 'subject' => ['required', 'string', 'max:200'], 'details' => ['nullable', 'string', 'max:3000']]));

        return $this->done("Request {$r->code} submitted.");
    }

    public function delegate(Request $request)
    {
        $data = $request->validate(['to_user_id' => ['required', 'integer', 'exists:users,id', 'not_in:'.$request->user()->id], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'reason' => ['nullable', 'string', 'max:255']]);
        $d = Delegation::create($data + ['from_user_id' => $request->user()->id]);
        Audit::log('approval.delegated', $d, $request->user()->name.' delegated approvals until '.$d->ends_on->format('d M Y'));

        return $this->done('Delegation saved. It expires automatically on the end date.');
    }

    public function assets(Request $request)
    {
        $tab = $request->input('tab', 'register');
        $u = $request->user();
        $manage = $u->hrCan('hr.assets');
        $assets = Asset::with(['assignments' => fn ($q) => $q->whereNull('returned_on')->with('staff')])
            ->when(! $manage, fn ($q) => $q->whereHas('assignments', fn ($a) => $a->whereNull('returned_on')->where('staff_id', $u->person?->id ?? 0)))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('tag', 'like', "%$s%")->orWhere('name', 'like', "%$s%")))->orderBy('tag')->get();
        $history = $tab === 'history' && $manage ? AssetAssignment::with(['asset', 'staff'])->latest('id')->take(60)->get() : collect();
        $overdue = AssetAssignment::whereNull('returned_on')->whereNotNull('due_back_on')->whereDate('due_back_on', '<', today())->count();

        return view('hr.assets.index', compact('tab', 'assets', 'history', 'manage', 'overdue') + ['peopleOptions' => $manage ? $this->peopleOptions() : []]);
    }

    public function storeAsset(Request $request)
    {
        $data = $request->validate(['tag' => ['required', 'string', 'max:30', 'unique:hr_assets,tag'], 'name' => ['required', 'string', 'max:120'], 'category' => ['required', 'string', 'max:40'],
            'serial' => ['nullable', 'string', 'max:80'], 'location' => ['nullable', 'string', 'max:80'], 'value' => ['nullable', 'numeric', 'min:0']]);
        $a = Asset::create($data + ['status' => 'available']);
        Audit::log('asset.registered', $a, "Asset {$a->tag} registered");

        return $this->done('Asset registered.');
    }

    public function assign(Request $request, Asset $asset, OperationsService $ops)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'due_back_on' => ['nullable', 'date', 'after:today'], 'condition' => ['nullable', 'string', 'max:40']]);
        $a = $ops->assign($asset, (int) $data['staff_id'], $data['due_back_on'] ?? null, $data['condition'] ?? null);

        return $this->done("Assigned. Receipt {$a->receipt_code}.");
    }

    public function returnAsset(Request $request, Asset $asset, OperationsService $ops)
    {
        $data = $request->validate(['condition' => ['nullable', 'string', 'max:40'], 'damaged' => ['nullable', 'boolean']]);
        $ops->returnAsset($asset, $data['condition'] ?? null, $request->boolean('damaged'));

        return $this->done('Returned.');
    }

    public function transfer(Request $request, Asset $asset, OperationsService $ops)
    {
        $ops->transfer($asset, (int) $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id']])['staff_id']);

        return $this->done('Transferred.');
    }

    public function missing(Request $request, Asset $asset, OperationsService $ops)
    {
        $ops->flagMissing($asset, $request->validate(['note' => ['required', 'string', 'max:255']])['note']);

        return $this->done('Flagged missing.');
    }

    public function offboarding(Request $request)
    {
        $tab = $request->input('tab', 'open');
        $cases = ExitCase::with(['staff', 'tasks'])->when($tab === 'open', fn ($q) => $q->where('status', 'open'), fn ($q) => $q->where('status', '!=', 'open'))->latest('last_day')->get();

        return view('hr.offboarding.index', compact('tab', 'cases') + ['peopleOptions' => $this->peopleOptions()]);
    }

    public function startExit(Request $request, OperationsService $ops)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'exit_type' => ['required', 'in:resignation,termination,end_of_contract,retirement,other'],
            'notice_date' => ['nullable', 'date'], 'last_day' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:2000']]);
        $c = $ops->startExit(Person::findOrFail($data['staff_id']), $data);

        return $this->done("Exit case {$c->code} opened with clearance tasks.", route('hr.offboarding.show', $c));
    }

    public function showExit(ExitCase $exit)
    {
        $exit->load(['staff', 'tasks.completer']);
        $assets = AssetAssignment::with('asset')->where('staff_id', $exit->staff_id)->whereNull('returned_on')->get();

        return view('hr.offboarding.show', ['c' => $exit, 'assets' => $assets]);
    }

    public function exitTask(ExitTask $task, OperationsService $ops)
    {
        $ops->completeExitTask($task);

        return $this->done('Clearance completed.');
    }

    public function updateExit(Request $request, ExitCase $exit)
    {
        $data = $request->validate(['exit_interview' => ['nullable', 'string', 'max:5000'], 'final_settlement' => ['nullable', 'numeric', 'min:0'], 'finance_verified' => ['nullable', 'boolean']]);
        $exit->update($data + ['finance_verified' => $request->boolean('finance_verified')]);
        Audit::log('exit.updated', $exit, "Exit {$exit->code} updated".($request->boolean('finance_verified') ? ' (Finance verification recorded)' : ''));

        return $this->done('Saved.');
    }

    public function completeExit(Request $request, ExitCase $exit, OperationsService $ops)
    {
        $ops->completeExit($exit, $request->input('exception_note'));

        return $this->done('Exit completed. The person is now marked exited.');
    }

    public function announcements(Request $request, OperationsService $ops)
    {
        $u = $request->user();
        // Scheduled announcements go live once their time has passed (no queue worker needed).
        Announcement::where('status', 'scheduled')->where('publish_at', '<=', now())->update(['status' => 'published']);
        $manage = $u->hrCan('hr.announce');
        $tab = $request->input('tab', $manage ? 'all' : 'feed');
        $me = $u->person;
        $list = Announcement::query()->when(! $manage || $tab === 'feed', fn ($q) => $q->where('status', 'published'))
            ->when($tab === 'drafts', fn ($q) => $q->whereIn('status', ['draft', 'scheduled']))->latest('id')->get()
            ->filter(fn ($a) => $manage || ! $me || $ops->audience($a)->whereKey($me->id)->exists())->values();
        $stats = $list->mapWithKeys(fn ($a) => [$a->id => ['audience' => $ops->audience($a)->count(), 'read' => $a->reads()->whereNotNull('read_at')->count(), 'ack' => $a->reads()->whereNotNull('acknowledged_at')->count(),
            'mine' => $me ? $a->reads()->where('staff_id', $me->id)->first() : null]]);

        return view('hr.announcements.index', compact('tab', 'list', 'stats', 'manage', 'me') + ['departments' => $this->departments()]);
    }

    public function read(Request $request, Announcement $announcement, OperationsService $ops)
    {
        $ops->markRead($announcement, $this->me(), $request->boolean('ack'));
        Cache::forget('hr.badges.'.$request->user()->id);

        return $this->done($request->boolean('ack') ? 'Acknowledged. Thank you.' : 'Marked as read.');
    }

    public function storeAnnouncement(Request $request, OperationsService $ops)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:10000'], 'audience' => ['required', 'in:all,department,worker_type'],
            'audience_value' => ['nullable', 'string', 'max:60', 'required_unless:audience,all'], 'requires_ack' => ['nullable', 'boolean'], 'publish_at' => ['nullable', 'date']]);
        $a = Announcement::create(collect($data)->except('publish_at')->all() + ['requires_ack' => $request->boolean('requires_ack'), 'status' => 'draft', 'created_by' => auth()->id()]);
        if ($request->input('after') === 'publish') {
            $ops->publish($a, $data['publish_at'] ?? null);
        }

        return $this->done('Announcement '.($a->fresh()->status).'. Shown in the HR app only; no email or SMS.');
    }

    public function publish(Announcement $announcement, OperationsService $ops)
    {
        $ops->publish($announcement);

        return $this->done('Published.');
    }

    public function archiveAnnouncement(Announcement $announcement)
    {
        $announcement->update(['status' => 'archived']);

        return $this->done('Archived.');
    }
}
