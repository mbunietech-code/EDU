<?php

namespace App\Hr\Services;

use App\Hr\Models\Attendance;
use App\Hr\Models\BalanceAdjustment;
use App\Hr\Models\LeaveBalance;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\LeaveType;
use App\Hr\Models\Person;
use App\Hr\Models\PublicHoliday;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\HrSettings;
use App\Hr\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Leave & holidays (module 10): eligibility by worker type, balances, no double booking. */
class LeaveService
{
    public function __construct(private ApprovalService $approvals)
    {
    }

    /** Working days between dates, skipping weekends and public holidays. */
    public function workingDays(Carbon $from, Carbon $to): float
    {
        $holidays = PublicHoliday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('date')->map(fn ($d) => $d->toDateString())->all();
        $weekend = HrSettings::weekendDays();
        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            if (! in_array($d->isoWeekday(), $weekend, true) && ! in_array($d->toDateString(), $holidays, true)) {
                $n++;
            }
        }

        return (float) $n;
    }

    public function balance(Person $p, LeaveType $type, int $year): LeaveBalance
    {
        return LeaveBalance::firstOrCreate(
            ['staff_id' => $p->id, 'leave_type_id' => $type->id, 'year' => $year],
            ['entitled' => $this->eligible($p, $type) ? (float) $type->days_per_year : 0]
        );
    }

    public function eligible(Person $p, LeaveType $type): bool
    {
        return ! $type->worker_types || in_array($p->worker_type, $type->worker_types, true);
    }

    public function available(LeaveBalance $b): float
    {
        $pending = (float) LeaveRequest::where('staff_id', $b->staff_id)->where('leave_type_id', $b->leave_type_id)
            ->where('status', 'pending')->whereYear('starts_on', $b->year)->sum('days');

        return round((float) $b->entitled + (float) $b->adjusted - (float) $b->taken - $pending, 2);
    }

    public function request(Person $p, array $data): LeaveRequest
    {
        $type = LeaveType::findOrFail($data['leave_type_id']);
        if (! $this->eligible($p, $type)) {
            throw new HrException($type->name.' is not available for '.strtolower($p->workerTypeLabel()).'s.');
        }
        $from = Carbon::parse($data['starts_on'])->startOfDay();
        $to = Carbon::parse($data['ends_on'])->startOfDay();
        if ($to->lt($from)) {
            throw new HrException('The end date is before the start date.');
        }
        if ($from->year !== $to->year) {
            throw new HrException('Split leave that crosses the new year into two requests.');
        }
        $days = $this->workingDays($from, $to);
        if ($days <= 0) {
            throw new HrException('Those dates are all weekends or public holidays.');
        }
        $overlap = LeaveRequest::where('staff_id', $p->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists();
        if ($overlap) {
            throw new HrException('These dates overlap another pending or approved leave request.');
        }
        $bal = $this->balance($p, $type, $from->year);
        if ((float) $type->days_per_year > 0 && $days > $this->available($bal) + 0.001) {
            throw new HrException("Not enough {$type->name} balance: {$days} day(s) requested, ".$this->available($bal).' available.');
        }

        return DB::transaction(function () use ($p, $type, $from, $to, $days, $data) {
            $r = LeaveRequest::create([
                'code' => Numbering::next('L'), 'staff_id' => $p->id, 'leave_type_id' => $type->id, 'starts_on' => $from, 'ends_on' => $to,
                'days' => $days, 'reason' => $data['reason'] ?? null, 'status' => 'pending', 'requested_by' => auth()->id(),
            ]);
            $this->approvals->submit('leave', $r, "{$type->name} leave · {$p->fullName()} · {$days} day(s)", $p->id);

            return $r;
        });
    }

    public function decided(LeaveRequest $r, bool $approved): void
    {
        if ($r->status !== 'pending') {
            return;
        }
        $r->update(['status' => $approved ? 'approved' : 'rejected']);
        if (! $approved) {
            return;
        }
        $bal = $this->balance($r->staff, $r->type, $r->starts_on->year);
        $bal->increment('taken', (float) $r->days);
        $weekend = HrSettings::weekendDays();
        for ($d = $r->starts_on->copy(); $d->lte($r->ends_on); $d->addDay()) {
            if (! in_array($d->isoWeekday(), $weekend, true)) {
                Attendance::updateOrCreate(['staff_id' => $r->staff_id, 'date' => $d->toDateString()], ['status' => 'leave', 'source' => 'leave', 'note' => $r->code]);
            }
        }
    }

    public function cancel(LeaveRequest $r): void
    {
        if ($r->status !== 'pending') {
            throw new HrException('Only pending requests can be cancelled.');
        }
        $r->update(['status' => 'cancelled']);
        \App\Hr\Models\Approval::where('approvable_type', 'leave')->where('approvable_id', $r->id)->where('status', 'pending')->update(['status' => 'cancelled']);
        Audit::log('leave.cancelled', $r, "Leave {$r->code} cancelled");
    }

    public function adjust(LeaveBalance $b, float $days, string $reason): void
    {
        DB::transaction(function () use ($b, $days, $reason) {
            BalanceAdjustment::create(['leave_balance_id' => $b->id, 'days' => $days, 'reason' => $reason, 'created_by' => auth()->id()]);
            $b->increment('adjusted', $days);
        });
        Audit::log('leave.balance_adjusted', $b, "Leave balance adjusted by {$days} day(s): {$reason}");
    }
}
