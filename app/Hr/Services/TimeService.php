<?php

namespace App\Hr\Services;

use App\Hr\Models\Attendance;
use App\Hr\Models\AttendanceCorrection;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\OvertimeRequest;
use App\Hr\Models\Person;
use App\Hr\Models\ShiftAssignment;
use App\Hr\Models\ShiftTemplate;
use App\Hr\Models\Timesheet;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\HrSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Attendance, timesheets, shifts and overtime (modules 08 and 09). */
class TimeService
{
    public function __construct(private ApprovalService $approvals)
    {
    }

    public function statusFor(?string $checkIn, ?string $shiftStart = null): string
    {
        if (! $checkIn) {
            return 'absent';
        }
        $start = Carbon::createFromTimeString($shiftStart ?: HrSettings::get('work_start'));
        $in = Carbon::createFromTimeString($checkIn);

        return $in->gt($start->copy()->addMinutes((int) HrSettings::get('late_after_minutes'))) ? 'late' : 'present';
    }

    /** Self-service check-in / check-out (no location captured). */
    public function clock(Person $p, string $action): Attendance
    {
        $today = today()->toDateString();
        $row = Attendance::firstOrNew(['staff_id' => $p->id, 'date' => $today]);
        if ($action === 'in') {
            if ($row->check_in) {
                throw new HrException('You already checked in today at '.substr($row->check_in, 0, 5).'.');
            }
            $shift = ShiftAssignment::where('staff_id', $p->id)->whereDate('date', $today)->first();
            $row->fill(['check_in' => now()->format('H:i:s'), 'status' => $this->statusFor(now()->format('H:i:s'), $shift?->starts_at), 'source' => 'self', 'recorded_by' => auth()->id()]);
        } else {
            if (! $row->check_in) {
                throw new HrException('Check in first.');
            }
            if ($row->check_out) {
                throw new HrException('You already checked out today.');
            }
            $row->check_out = now()->format('H:i:s');
        }
        $row->save();
        Audit::log('attendance.'.$action, $row, $p->fullName().' checked '.$action);

        return $row;
    }

    public function record(array $data): Attendance
    {
        $row = Attendance::updateOrCreate(['staff_id' => $data['staff_id'], 'date' => $data['date']], [
            'check_in' => $data['check_in'] ?: null, 'check_out' => $data['check_out'] ?: null,
            'status' => $data['status'] ?? $this->statusFor($data['check_in'] ?: null), 'source' => 'manual', 'note' => $data['note'] ?? null, 'recorded_by' => auth()->id(),
        ]);
        Audit::log('attendance.recorded', $row, 'Attendance recorded by HR for staff #'.$data['staff_id'].' on '.$data['date']);

        return $row;
    }

    public function requestCorrection(Person $p, array $data): AttendanceCorrection
    {
        return DB::transaction(function () use ($p, $data) {
            $c = AttendanceCorrection::create(['staff_id' => $p->id, 'date' => $data['date'], 'check_in' => $data['check_in'] ?: null,
                'check_out' => $data['check_out'] ?: null, 'reason' => $data['reason'], 'status' => 'pending', 'requested_by' => auth()->id()]);
            $this->approvals->submit('attendance_correction', $c, 'Attendance correction · '.$p->fullName().' · '.Carbon::parse($data['date'])->format('d M'), $p->id);

            return $c;
        });
    }

    public function correctionDecided(AttendanceCorrection $c, bool $approved): void
    {
        if ($c->status !== 'pending') {
            return;
        }
        $c->update(['status' => $approved ? 'approved' : 'rejected']);
        if ($approved) {
            $row = Attendance::firstOrNew(['staff_id' => $c->staff_id, 'date' => $c->date->toDateString()]);
            $row->fill(['check_in' => $c->check_in ?? $row->check_in, 'check_out' => $c->check_out ?? $row->check_out, 'source' => 'correction',
                'note' => 'Corrected: '.$c->reason]);
            $row->status = $this->statusFor($row->check_in);
            $row->save();
        }
    }

    /** Hours worked in a week from attendance, plus approved overtime. */
    public function weekHours(int $staffId, Carbon $weekStart): array
    {
        $end = $weekStart->copy()->addDays(6);
        $hours = 0.0;
        foreach (Attendance::where('staff_id', $staffId)->whereBetween('date', [$weekStart->toDateString(), $end->toDateString()])->get() as $a) {
            if ($a->check_in && $a->check_out) {
                $hours += max(0, Carbon::createFromTimeString($a->check_out)->diffInMinutes(Carbon::createFromTimeString($a->check_in), true) / 60 - 1);
            }
        }
        $ot = (float) OvertimeRequest::where('staff_id', $staffId)->where('status', 'approved')->whereBetween('date', [$weekStart->toDateString(), $end->toDateString()])->sum('hours');

        return ['hours' => round($hours, 2), 'overtime' => round($ot, 2)];
    }

    public function submitTimesheet(Person $p, Carbon $weekStart, ?string $notes): Timesheet
    {
        $weekStart = $weekStart->copy()->startOfWeek();
        $t = Timesheet::firstOrNew(['staff_id' => $p->id, 'week_start' => $weekStart->toDateString()]);
        if ($t->exists && in_array($t->status, ['pending', 'approved'], true)) {
            throw new HrException('This week is already submitted.');
        }
        $h = $this->weekHours($p->id, $weekStart);

        return DB::transaction(function () use ($t, $h, $notes, $p, $weekStart) {
            $t->fill(['hours' => $h['hours'], 'overtime_hours' => $h['overtime'], 'notes' => $notes, 'status' => 'pending', 'submitted_by' => auth()->id()])->save();
            $this->approvals->submit('timesheet', $t, 'Timesheet · '.$p->fullName().' · week of '.$weekStart->format('d M'), $p->id);

            return $t;
        });
    }

    /** @return array{assignment:ShiftAssignment, warnings:list<string>} */
    public function assignShift(int $staffId, string $date, ?int $templateId, ?string $label = null): array
    {
        $tpl = $templateId ? ShiftTemplate::findOrFail($templateId) : null;
        $warnings = [];
        $existing = ShiftAssignment::where('staff_id', $staffId)->whereDate('date', $date)->first();
        if ($existing) {
            $warnings[] = 'Replaced an existing shift ('.$existing->label.') on '.Carbon::parse($date)->format('d M').'.';
        }
        if (LeaveRequest::where('staff_id', $staffId)->where('status', 'approved')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->exists()) {
            $warnings[] = 'This person is on approved leave that day.';
        }
        $prev = ShiftAssignment::where('staff_id', $staffId)->whereDate('date', Carbon::parse($date)->subDay())->first();
        if ($tpl && $prev?->ends_at && $tpl->starts_at && Carbon::parse($prev->ends_at)->gt(Carbon::parse($tpl->starts_at)) && $prev->ends_at > '20:00:00') {
            $warnings[] = 'Short rest: the previous shift ends late ('.substr($prev->ends_at, 0, 5).').';
        }
        $a = ShiftAssignment::updateOrCreate(['staff_id' => $staffId, 'date' => $date], [
            'shift_template_id' => $tpl?->id, 'label' => $tpl?->code ?? strtoupper($label ?: 'OFF'),
            'starts_at' => $tpl?->starts_at, 'ends_at' => $tpl?->ends_at, 'created_by' => auth()->id(),
        ]);

        return ['assignment' => $a, 'warnings' => $warnings];
    }

    public function copyWeek(Carbon $fromWeek, Carbon $toWeek): int
    {
        $n = 0;
        foreach (ShiftAssignment::whereBetween('date', [$fromWeek->toDateString(), $fromWeek->copy()->addDays(6)->toDateString()])->get() as $s) {
            $target = $toWeek->copy()->addDays($s->date->diffInDays($fromWeek, true))->toDateString();
            ShiftAssignment::updateOrCreate(['staff_id' => $s->staff_id, 'date' => $target], $s->only(['shift_template_id', 'label', 'starts_at', 'ends_at']) + ['created_by' => auth()->id()]);
            $n++;
        }
        Audit::log('shifts.week_copied', null, "{$n} shift(s) copied to week of ".$toWeek->format('d M Y'));

        return $n;
    }

    public function requestOvertime(Person $p, array $data): OvertimeRequest
    {
        if ((float) $data['hours'] <= 0 || (float) $data['hours'] > 12) {
            throw new HrException('Overtime must be between 0.5 and 12 hours for one day.');
        }
        if (OvertimeRequest::where('staff_id', $p->id)->whereDate('date', $data['date'])->whereIn('status', ['pending', 'approved'])->exists()) {
            throw new HrException('There is already an overtime request for that day.');
        }

        return DB::transaction(function () use ($p, $data) {
            $o = OvertimeRequest::create(['staff_id' => $p->id, 'date' => $data['date'], 'hours' => $data['hours'], 'reason' => $data['reason'], 'status' => 'pending', 'requested_by' => auth()->id()]);
            $this->approvals->submit('overtime', $o, 'Overtime · '.$p->fullName().' · '.$o->hours.'h on '.$o->date->format('d M'), $p->id);

            return $o;
        });
    }
}
