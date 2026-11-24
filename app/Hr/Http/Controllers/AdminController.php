<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Applicant;
use App\Hr\Models\Attendance;
use App\Hr\Models\AuditLog;
use App\Hr\Models\ExitCase;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\Person;
use App\Hr\Models\Policy;
use App\Hr\Models\PolicyVersion;
use App\Hr\Services\OperationsService;
use App\Hr\Support\Audit;
use App\Hr\Support\HrSettings;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AdminController extends Controller
{
    /** Headcount, turnover, absence, recruitment; small groups masked. */
    private function metrics(int $year, ?int $dept): array
    {
        $min = (int) HrSettings::get('small_group_threshold');
        $people = Person::withTrashed()->when($dept, fn ($q) => $q->where('finance_department_id', $dept));
        $headcount = [];
        for ($m = 1; $m <= 12; $m++) {
            $end = \Illuminate\Support\Carbon::create($year, $m, 1)->endOfMonth();
            $headcount[$end->format('M')] = (clone $people)->where(fn ($q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $end))
                ->where(fn ($q) => $q->whereNull('engagement_end_date')->orWhereDate('engagement_end_date', '>', $end))->where('status', '!=', 'exited')->count();
        }
        $active = (clone $people)->active()->with('department')->get();
        $byDept = $active->groupBy(fn ($p) => $p->department?->name ?? 'No department')->map->count()->sortDesc();
        $byType = $active->groupBy(fn ($p) => $p->workerTypeLabel())->map->count();
        $exits = ExitCase::whereYear('last_day', $year)->where('status', 'completed')->count();
        $avg = max(1, array_sum($headcount) / 12);
        $ids = $active->pluck('id');
        $leaveDays = (float) LeaveRequest::whereIn('staff_id', $ids)->where('status', 'approved')->whereYear('starts_on', $year)->sum('days');
        $att = Attendance::whereIn('staff_id', $ids)->whereYear('date', $year);
        $attTotal = (clone $att)->count();
        $mask = fn ($c) => $c->map(fn ($v) => $v < $min ? '<'.$min : $v);

        return [
            'headcount' => $headcount, 'byDept' => $mask($byDept), 'byType' => $byType, 'exits' => $exits,
            'turnover' => round($exits / $avg * 100, 1), 'leaveDays' => $leaveDays,
            'attendanceRate' => $attTotal ? round((clone $att)->whereIn('status', ['present', 'late'])->count() / $attTotal * 100, 1) : null,
            'lateRate' => $attTotal ? round((clone $att)->where('status', 'late')->count() / $attTotal * 100, 1) : null,
            'funnel' => collect(\App\Hr\Services\TalentService::STAGES)->map(fn ($l, $s) => Applicant::where('stage', $s)->whereYear('created_at', $year)->count()),
            'min' => $min,
        ];
    }

    public function reports(Request $request)
    {
        $year = (int) $request->input('year', today()->year);
        $dept = $request->integer('department') ?: null;

        return view('hr.reports.index', ['m' => $this->metrics($year, $dept), 'year' => $year, 'dept' => $dept, 'departments' => $this->departments(), 'tab' => $request->input('tab', 'headcount')]);
    }

    public function export(Request $request, string $format)
    {
        $year = (int) $request->input('year', today()->year);
        $m = $this->metrics($year, $request->integer('department') ?: null);
        Audit::log('report.exported', null, "HR report {$year} exported as {$format}");
        if ($format === 'pdf') {
            return Pdf::loadView('hr.reports.pdf', ['m' => $m, 'year' => $year])->download("hr-report-{$year}.pdf");
        }
        $rows = [['Metric', 'Value'], ['Year', $year], ['Turnover %', $m['turnover']], ['Exits', $m['exits']], ['Approved leave days', $m['leaveDays']], ['Attendance %', $m['attendanceRate']], ['Late %', $m['lateRate']], [], ['Month', 'Headcount']];
        foreach ($m['headcount'] as $k => $v) {
            $rows[] = [$k, $v];
        }
        $rows[] = [];
        $rows[] = ['Department', 'Active people'];
        foreach ($m['byDept'] as $k => $v) {
            $rows[] = [$k, $v];
        }

        return $this->csv("hr-report-{$year}.csv", $rows);
    }

    public function policies(Request $request)
    {
        // Scheduled versions become current on their effective date.
        foreach (PolicyVersion::where('status', 'scheduled')->whereDate('effective_on', '<=', today())->get() as $v) {
            PolicyVersion::where('policy_id', $v->policy_id)->where('status', 'current')->update(['status' => 'superseded']);
            $v->update(['status' => 'current']);
        }
        $manage = $request->user()->hrCan('hr.policies');
        $me = $request->user()->person;
        $policies = Policy::with(['versions' => fn ($q) => $q->withCount('acks')])->orderBy('code')->get();
        $active = Person::active()->count();
        $myAcks = $me ? \App\Hr\Models\PolicyAck::where('staff_id', $me->id)->pluck('policy_version_id')->all() : [];

        return view('hr.policies.index', compact('policies', 'manage', 'active', 'me', 'myAcks') + ['tab' => $request->input('tab', 'library')]);
    }

    public function storePolicy(Request $request)
    {
        $p = Policy::create($request->validate(['code' => ['required', 'string', 'max:20', 'unique:hr_policies,code'], 'title' => ['required', 'string', 'max:150'], 'category' => ['nullable', 'string', 'max:40']]));
        Audit::log('policy.created', $p, 'Policy created: '.$p->title);

        return $this->done('Policy created. Add its first version.');
    }

    public function storeVersion(Request $request, Policy $policy)
    {
        $data = $request->validate(['version' => ['required', 'string', 'max:10'], 'effective_on' => ['required', 'date'], 'body' => ['required', 'string', 'max:50000']]);
        $policy->versions()->create($data + ['status' => 'draft', 'requires_ack' => $request->boolean('requires_ack')]);

        return $this->done('Draft version saved. Publish it to make it current.');
    }

    public function publishVersion(PolicyVersion $version, OperationsService $ops)
    {
        $ops->publishVersion($version);

        return $this->done('Published. The previous version stays in history.');
    }

    public function ack(PolicyVersion $version, OperationsService $ops)
    {
        abort_unless($version->status === 'current', 422, 'Only the current version can be acknowledged.');
        $ops->acknowledge($version, $this->me());

        return $this->done('Acknowledged.');
    }

    public function settings(Request $request)
    {
        $tab = $request->input('tab', 'roles');
        $users = $tab === 'roles' ? User::when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))->orderBy('name')->paginate(20)->withQueryString() : null;
        $logs = $tab === 'audit' ? AuditLog::latest('id')->when($request->input('q'), fn ($q, $s) => $q->where('summary', 'like', "%$s%"))->paginate(25)->withQueryString() : null;
        $broken = $tab === 'audit' && $request->boolean('verify') ? (Audit::verifyChain() ?? 0) : null;

        return view('hr.settings.index', compact('tab', 'users', 'logs', 'broken') + ['settings' => HrSettings::all(), 'financeConfigured' => (bool) config('services.finance.key')]);
    }

    public function saveRules(Request $request)
    {
        $data = $request->validate([
            'work_start' => ['required', 'date_format:H:i'], 'work_end' => ['required', 'date_format:H:i'], 'late_after_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'weekend_days' => ['required', 'string', 'max:10'], 'leave_approver' => ['required', 'in:manager,hr'], 'overtime_multiplier' => ['required', 'numeric', 'min:1', 'max:3'],
            'monthly_hours' => ['required', 'numeric', 'min:100', 'max:260'], 'paye_bands' => ['required', 'json'], 'nssf_employee_rate' => ['required', 'numeric', 'min:0', 'max:0.5'],
            'nssf_employer_rate' => ['required', 'numeric', 'min:0', 'max:0.5'], 'sdl_rate' => ['required', 'numeric', 'min:0', 'max:0.2'], 'wcf_rate' => ['required', 'numeric', 'min:0', 'max:0.2'],
            'small_group_threshold' => ['required', 'integer', 'min:1', 'max:10'], 'applicant_retention_months' => ['required', 'integer', 'min:1', 'max:60'],
        ]);
        $before = HrSettings::all();
        foreach ($data as $k => $v) {
            HrSettings::set($k, (string) $v);
        }
        Audit::log('settings.rules', null, 'HR rules changed', ['before' => array_intersect_key($before, $data)]);

        return $this->done('Rules saved.');
    }

    public function role(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', 'in:none,hr_manager,hr_officer,line_manager,employee,executive']]);
        abort_if($user->isSuperAdmin(), 403, 'Super admins are managed on the main site.');
        abort_if($user->id === $request->user()->id, 403, 'You cannot change your own HR role.');
        abort_if($user->is_admin && $user->permissions === null, 403, 'This admin has all permissions. Give them a restricted permission list on the Team screen first.');
        $keep = array_values(array_filter($user->permissionKeys(), fn ($k) => ! str_starts_with($k, 'hr.')));
        $new = $data['role'] === 'none' ? $keep : array_values(array_unique(array_merge($keep, config("hr.roles.{$data['role']}.permissions"))));
        $before = $user->hrRoleLabel();
        $user->forceFill(['permissions' => $new])->save();
        // Changing permissions ends the user's other sessions (blueprint: "husimamia sessions").
        \DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::log('settings.role', $user, "HR role for {$user->name}: {$before} → ".$user->fresh()->hrRoleLabel().' (sessions ended)');

        return $this->done('Role updated and the user\'s sessions were signed out.');
    }

    public function financeTest()
    {
        if (! config('services.finance.key')) {
            return back()->with('error', 'FINANCE_API_KEY is not set in .env.');
        }
        try {
            $r = Http::timeout(8)->acceptJson()->withHeaders(['X-Finance-Key' => config('services.finance.key')])->get(rtrim(config('services.finance.url'), '/').'/ping');
        } catch (\Throwable $e) {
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

        return $this->csv('hr-audit-'.today()->toDateString().'.csv', $rows);
    }
}
