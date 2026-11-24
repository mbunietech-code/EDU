<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Attendance;
use App\Hr\Models\AttendanceCorrection;
use App\Hr\Models\LeaveBalance;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\LeaveType;
use App\Hr\Models\OvertimeRequest;
use App\Hr\Models\Person;
use App\Hr\Models\PublicHoliday;
use App\Hr\Models\ShiftAssignment;
use App\Hr\Models\ShiftTemplate;
use App\Hr\Models\Timesheet;
use App\Hr\Services\LeaveService;
use App\Hr\Services\TimeService;
use App\Hr\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class TimeController extends Controller
{
    /** Staff see their own rows; managers their team; HR everyone. */
    private function scopeIds(): ?array
    {
        $u = auth()->user();
        if ($u->hrCan('hr.attendance.manage')) {
            return null;
        }

        return array_merge($u->teamStaffIds(), $u->person ? [$u->person->id] : []);
    }

    public function attendance(Request $request, TimeService $time)
    {
        $tab = $request->input('tab', 'daily');
        $date = $request->date('date') ?? today();
        $ids = $this->scopeIds();
        $people = Person::with('department')->active()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))
            ->when($request->input('department'), fn ($q, $d) => $q->where('finance_department_id', $d))->orderBy('first_name')->get();
        $logs = Attendance::whereIn('staff_id', $people->pluck('id'))->whereDate('date', $date)->get()->keyBy('staff_id');
        $status = $request->input('status');
        $rows = $people->map(fn ($p) => ['p' => $p, 'a' => $logs[$p->id] ?? null])->filter(fn ($r) => ! $status || ($r['a']?->status ?? 'missing') === $status)->values();
        $stats = ['in' => $logs->whereIn('status', ['present', 'late'])->count(), 'late' => $logs->where('status', 'late')->count(),
            'missing' => $people->count() - $logs->count(), 'corrections' => AttendanceCorrection::where('status', 'pending')->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->count()];
        $weekStart = ($request->date('week') ?? today())->copy()->startOfWeek();
        $week = $tab === 'week' ? Attendance::whereIn('staff_id', $people->pluck('id'))->whereBetween('date', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])->get()->groupBy('staff_id') : collect();
        $corrections = $tab === 'exceptions' ? AttendanceCorrection::with('staff')->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->latest('id')->take(30)->get() : collect();
        $timesheets = $tab === 'timesheets' ? Timesheet::with('staff')->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->latest('week_start')->take(30)->get() : collect();

        return view('hr.attendance.index', compact('tab', 'date', 'rows', 'stats', 'week', 'weekStart', 'people', 'corrections', 'timesheets', 'status') + [
            'departments' => $this->departments(), 'me' => auth()->user()->person, 'myWeek' => auth()->user()->person ? $time->weekHours(auth()->user()->person->id, today()->startOfWeek()) : null,
        ]);
    }

    public function exportAttendance(Request $request)
    {
        $from = $request->date('from') ?? today()->startOfMonth();
        $to = $request->date('to') ?? today();
        $rows = [['Date', 'Person ID', 'Name', 'Check in', 'Check out', 'Status', 'Source']];
        foreach (Attendance::with('staff')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date')->get() as $a) {
            $rows[] = [$a->date->toDateString(), $a->staff?->staff_number, $a->staff?->fullName(), $a->check_in, $a->check_out, $a->status, $a->source];
        }

        return $this->csv('attendance-'.$from->toDateString().'-'.$to->toDateString().'.csv', $rows);
    }

    public function record(Request $request, TimeService $time)
    {
        $time->record($request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'date' => ['required', 'date', 'before_or_equal:today'],
            'check_in' => ['nullable', 'date_format:H:i'], 'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'], 'status' => ['nullable', 'in:present,late,absent,leave,off'], 'note' => ['nullable', 'string', 'max:255']]));

        return $this->done('Attendance saved.');
    }

    public function correction(Request $request, TimeService $time)
    {
        $data = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'check_in' => ['nullable', 'date_format:H:i'], 'check_out' => ['nullable', 'date_format:H:i'], 'reason' => ['required', 'string', 'max:500']]);
        $time->requestCorrection($this->me(), $data);

        return $this->done('Correction sent to your manager.');
    }

    public function timesheet(Request $request, TimeService $time)
    {
        $data = $request->validate(['week' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:500']]);
        $time->submitTimesheet($this->me(), Carbon::parse($data['week']), $data['notes'] ?? null);

        return $this->done('Timesheet submitted for approval.');
    }

    public function shifts(Request $request)
    {
        $tab = $request->input('tab', 'planner');
        $weekStart = ($request->date('week') ?? today())->copy()->startOfWeek();
        $ids = $this->scopeIds();
        $canPlan = auth()->user()->hrCan('hr.shifts.manage') || auth()->user()->isLineManager();
        $people = Person::active()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('first_name')->get();
        $shifts = ShiftAssignment::whereIn('staff_id', $people->pluck('id'))->whereBetween('date', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])->get()
            ->groupBy('staff_id')->map(fn ($g) => $g->keyBy(fn ($s) => $s->date->toDateString()));
        $leave = LeaveRequest::whereIn('staff_id', $people->pluck('id'))->where('status', 'approved')->whereDate('starts_on', '<=', $weekStart->copy()->addDays(6))->whereDate('ends_on', '>=', $weekStart)->get();
        $templates = ShiftTemplate::where('is_active', true)->get();
        $overtime = OvertimeRequest::with('staff')->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->latest('date')->take(40)->get();

        return view('hr.shifts.index', compact('tab', 'weekStart', 'people', 'shifts', 'leave', 'templates', 'overtime', 'canPlan') + ['me' => auth()->user()->person]);
    }

    public function assign(Request $request, TimeService $time)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'date' => ['required', 'date'], 'shift_template_id' => ['nullable', 'integer'], 'label' => ['nullable', 'in:OFF,PROJ,LEAVE']]);
        $this->assertCanActOn((int) $data['staff_id'], 'hr.shifts.manage');
        $r = $time->assignShift((int) $data['staff_id'], $data['date'], $data['shift_template_id'] ?? null, $data['label'] ?? null);

        return back()->with('success', 'Shift saved.')->with('error', $r['warnings'] ? 'Warning: '.implode(' ', $r['warnings']) : null);
    }

    public function copyWeek(Request $request, TimeService $time)
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'different:from']]);
        $n = $time->copyWeek(Carbon::parse($data['from'])->startOfWeek(), Carbon::parse($data['to'])->startOfWeek());

        return $this->done("{$n} shift(s) copied.");
    }

    public function storeTemplate(Request $request)
    {
        $t = ShiftTemplate::create($request->validate(['name' => ['required', 'string', 'max:60'], 'code' => ['required', 'string', 'max:10'], 'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['required', 'date_format:H:i']]));
        Audit::log('shifts.template', $t, 'Shift template saved: '.$t->name);

        return $this->done('Shift template saved.');
    }

    public function overtime(Request $request, TimeService $time)
    {
        $data = $request->validate(['date' => ['required', 'date'], 'hours' => ['required', 'numeric', 'min:0.5', 'max:12'], 'reason' => ['required', 'string', 'max:500'], 'staff_id' => ['nullable', 'integer']]);
        $p = ! empty($data['staff_id']) ? Person::findOrFail($data['staff_id']) : $this->me();
        $this->assertCanActOn($p->id, 'hr.shifts.manage');
        $time->requestOvertime($p, $data);

        return $this->done('Overtime request sent for approval. Only approved overtime goes to payroll.');
    }

    public function leave(Request $request, LeaveService $svc)
    {
        $tab = $request->input('tab', 'requests');
        $ids = auth()->user()->hrCan('hr.leave.manage') ? null : array_merge(auth()->user()->teamStaffIds(), auth()->user()->person ? [auth()->user()->person->id] : []);
        $requests = LeaveRequest::with(['staff', 'type'])->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(20)->withQueryString();
        $types = LeaveType::orderBy('name')->get();
        $year = (int) $request->input('year', today()->year);
        $balances = $tab === 'balances' ? Person::active()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('first_name')->get()
            ->map(fn ($p) => ['p' => $p, 'rows' => $types->where('is_active', true)->filter(fn ($t) => $svc->eligible($p, $t))->map(fn ($t) => $svc->balance($p, $t, $year))]) : collect();
        $upcoming = LeaveRequest::with(['staff', 'type'])->where('status', 'approved')->whereBetween('starts_on', [today(), today()->addDays(30)])
            ->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->orderBy('starts_on')->get();
        $stats = ['pending' => LeaveRequest::where('status', 'pending')->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->count(),
            'approvedMonth' => LeaveRequest::where('status', 'approved')->whereMonth('updated_at', today()->month)->when($ids !== null, fn ($q) => $q->whereIn('staff_id', $ids ?: [0]))->count(),
            'upcoming' => $upcoming->count()];
        $holidays = PublicHoliday::whereYear('date', $year)->orderBy('date')->get();
        $me = auth()->user()->person;
        $myTypes = $me ? $types->where('is_active', true)->filter(fn ($t) => $svc->eligible($me, $t))->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$svc->available($svc->balance($me, $t, $year)).' days left)'])->all() : [];

        return view('hr.leave.index', compact('tab', 'requests', 'types', 'balances', 'upcoming', 'stats', 'holidays', 'year', 'me', 'myTypes'));
    }

    public function requestLeave(Request $request, LeaveService $svc)
    {
        $data = $request->validate(['leave_type_id' => ['required', 'integer', 'exists:hr_leave_types,id'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'reason' => ['nullable', 'string', 'max:1000'], 'staff_id' => ['nullable', 'integer']]);
        $p = ! empty($data['staff_id']) && auth()->user()->hrCan('hr.leave.manage') ? Person::findOrFail($data['staff_id']) : $this->me();
        $r = $svc->request($p, $data);

        return $this->done("Leave request {$r->code} sent for approval ({$r->days} working day(s)).");
    }

    public function cancelLeave(LeaveRequest $leave, LeaveService $svc)
    {
        $this->assertCanActOn($leave->staff_id, 'hr.leave.manage');
        $svc->cancel($leave);

        return $this->done('Leave request cancelled.');
    }

    public function storeType(Request $request)
    {
        $t = LeaveType::create($this->typeData($request));
        Audit::log('leave.type', $t, 'Leave type saved: '.$t->name);

        return $this->done('Leave type added.');
    }

    public function updateType(Request $request, LeaveType $type)
    {
        $type->update($this->typeData($request, $type) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('leave.type', $type, 'Leave type updated: '.$type->name);

        return $this->done('Leave type updated.');
    }

    public function adjust(Request $request, LeaveBalance $balance, LeaveService $svc)
    {
        $data = $request->validate(['days' => ['required', 'numeric', 'not_in:0', 'between:-60,60'], 'reason' => ['required', 'string', 'max:255']]);
        $svc->adjust($balance, (float) $data['days'], $data['reason']);

        return $this->done('Balance adjusted.');
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate(['date' => ['required', 'date'], 'name' => ['required', 'string', 'max:120']]);
        PublicHoliday::updateOrCreate(['date' => $data['date']], ['name' => $data['name']]);
        Audit::log('leave.holiday', null, 'Public holiday saved: '.$data['name'].' '.$data['date']);

        return $this->done('Holiday saved. Leave day counts skip it.');
    }

    public function exportLeave()
    {
        $rows = [['Request', 'Person ID', 'Name', 'Type', 'From', 'To', 'Days', 'Status']];
        foreach (LeaveRequest::with(['staff', 'type'])->orderBy('starts_on')->get() as $l) {
            $rows[] = [$l->code, $l->staff?->staff_number, $l->staff?->fullName(), $l->type?->name, $l->starts_on->toDateString(), $l->ends_on->toDateString(), $l->days, $l->status];
        }

        return $this->csv('leave-'.today()->toDateString().'.csv', $rows);
    }

    private function typeData(Request $request, ?LeaveType $type = null): array
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20', Rule::unique('hr_leave_types', 'code')->ignore($type?->id)], 'name' => ['required', 'string', 'max:80'],
            'days_per_year' => ['required', 'numeric', 'min:0', 'max:365'], 'worker_types' => ['nullable', 'array'], 'worker_types.*' => [Rule::in(array_keys(config('hr.worker_types')))]]);

        return $data + ['paid' => $request->boolean('paid'), 'requires_document' => $request->boolean('requires_document'), 'worker_types' => $data['worker_types'] ?? null];
    }
}
