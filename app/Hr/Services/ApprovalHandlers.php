<?php

namespace App\Hr\Services;

use App\Hr\Models\Approval;
use Illuminate\Database\Eloquent\Model;

/** Applies an approval decision to its source record, exactly once. */
class ApprovalHandlers
{
    public function handle(string $type, Model $doc, bool $approved, Approval $a): void
    {
        match ($type) {
            'leave' => app(LeaveService::class)->decided($doc, $approved),
            'attendance_correction' => app(TimeService::class)->correctionDecided($doc, $approved),
            'payroll' => app(PayrollService::class)->decided($doc, $approved, $a),
            'salary_change' => app(PayrollService::class)->salaryChangeDecided($doc, $approved),
            'profile_change' => app(ProfileChangeService::class)->decided($doc, $approved),
            default => $doc->forceFill(['status' => $approved ? 'approved' : 'rejected'])->save(),
        };
    }
}
