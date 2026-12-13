<?php

namespace App\Hr\Services;

use App\Hr\Models\Approval;
use App\Hr\Models\AttendanceCorrection;
use App\Hr\Models\Delegation;
use App\Hr\Models\HrRequest;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\OvertimeRequest;
use App\Hr\Models\PayrollPeriod;
use App\Hr\Models\Person;
use App\Hr\Models\SalaryChange;
use App\Hr\Models\Timesheet;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One approval inbox for every HR workflow (blueprint module 16).
 * Routing: to the person's line manager (or their active delegate), or to
 * anyone holding the required permission. Nobody approves their own request
 * or a request about themselves. An approved action updates its source once.
 */
class ApprovalService
{
    public const TYPES = [
        'leave' => [LeaveRequest::class, 'Leave request', 'hr.leave.manage'],
        'overtime' => [OvertimeRequest::class, 'Overtime request', 'hr.shifts.manage'],
        'attendance_correction' => [AttendanceCorrection::class, 'Attendance correction', 'hr.attendance.manage'],
        'timesheet' => [Timesheet::class, 'Timesheet', 'hr.attendance.manage'],
        'payroll' => [PayrollPeriod::class, 'Payroll draft', 'hr.payroll.approve'],
        'salary_change' => [SalaryChange::class, 'Salary change', 'hr.payroll.approve'],
        'request' => [HrRequest::class, 'Staff request', 'hr.people.manage'],
        'profile_change' => [HrRequest::class, 'Personal details change', 'hr.people.manage'],
    ];

    /** Types the line manager may decide for their team. */
    private const MANAGER_TYPES = ['leave', 'overtime', 'attendance_correction', 'timesheet', 'request'];

    public function submit(string $type, Model $doc, string $title, ?int $subjectStaffId): Approval
    {
        if (Approval::where('approvable_type', $type)->where('approvable_id', $doc->getKey())->whereIn('status', ['pending', 'info_requested'])->exists()) {
            throw new HrException('This item is already waiting for a decision.');
        }
        $assignee = null;
        if (in_array($type, self::MANAGER_TYPES, true) && $subjectStaffId) {
            $manager = Person::find($subjectStaffId)?->manager;
            if ($manager?->user_id && ! ($type === 'leave' && \App\Hr\Support\HrSettings::get('leave_approver') === 'hr')) {
                $assignee = $manager->user_id;
            }
        }
        $a = Approval::create([
            'approvable_type' => $type, 'approvable_id' => $doc->getKey(), 'title' => mb_substr($title, 0, 200), 'status' => 'pending',
            'requested_by' => auth()->id(), 'subject_staff_id' => $subjectStaffId, 'assignee_user_id' => $assignee,
            'required_permission' => self::TYPES[$type][2],
        ]);
        Audit::log('approval.requested', $doc, $title.' sent for approval');

        return $a;
    }

    /** @return array{0:bool,1:string} */
    public function check(User $user, Approval $a): array
    {
        if (! in_array($a->status, ['pending', 'info_requested'], true)) {
            return [false, 'Already decided.'];
        }
        if ((int) $a->requested_by === (int) $user->id || ($a->subject_staff_id && (int) $user->person?->id === (int) $a->subject_staff_id)) {
            return [false, 'No self-approval: someone else must decide this.'];
        }
        if ($a->approvable_type === 'payroll') {
            $doc = $this->document($a);
            if ((int) $doc->created_by === (int) $user->id) {
                return [false, 'You prepared this payroll draft; another HR approver must approve it.'];
            }
        }
        if ($a->assignee_user_id && (int) $a->assignee_user_id === (int) $user->id) {
            return [true, ''];
        }
        if ($a->assignee_user_id && Delegation::where('from_user_id', $a->assignee_user_id)->where('to_user_id', $user->id)
            ->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->exists()) {
            return [true, ''];
        }
        if ($user->hrCan($a->required_permission)) {
            return [true, ''];
        }

        return [false, 'Assigned to '.($a->assignee?->name ?? 'HR approvers').'.'];
    }

    public function decide(Approval $a, string $action, ?string $comment): void
    {
        $user = auth()->user();
        [$ok, $why] = $this->check($user, $a);
        if (! $ok) {
            Audit::log('approval.blocked', $a, 'Decision blocked: '.$why.' · '.$a->title);
            throw new HrException($why);
        }
        if (in_array($action, ['reject', 'info'], true) && trim((string) $comment) === '') {
            throw new HrException('Add a comment when rejecting or asking for more information.');
        }
        $status = ['approve' => 'approved', 'reject' => 'rejected', 'info' => 'info_requested'][$action] ?? throw new HrException('Unknown decision.');

        DB::transaction(function () use ($a, $status, $comment, $user) {
            $a = Approval::lockForUpdate()->find($a->id);
            if (! in_array($a->status, ['pending', 'info_requested'], true)) {
                throw new HrException('Already decided.');
            }
            $delegatedFrom = $a->assignee_user_id && (int) $a->assignee_user_id !== (int) $user->id && ! $user->hrCan($a->required_permission) ? $a->assignee_user_id : null;
            $a->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'comment' => $comment, 'delegated_from_user_id' => $delegatedFrom]);
            $doc = $this->document($a);
            if ($status !== 'info_requested') {
                app(ApprovalHandlers::class)->handle($a->approvable_type, $doc, $status === 'approved', $a);
            }
            Audit::log('approval.'.$status, $doc, $a->title.' '.str_replace('_', ' ', $status).($comment ? ': '.$comment : ''));
        });
    }

    public function resubmit(Approval $a): void
    {
        if ($a->status !== 'info_requested') {
            throw new HrException('Only items waiting for information can be sent back.');
        }
        $a->update(['status' => 'pending']);
        Audit::log('approval.resubmitted', $a, $a->title.' answered and sent back');
    }

    public function document(Approval $a): Model
    {
        return (self::TYPES[$a->approvable_type][0])::findOrFail($a->approvable_id);
    }

    /** Pending approvals the user can decide. */
    public function inbox(User $user)
    {
        return Approval::with(['requester', 'subject', 'assignee'])->whereIn('status', ['pending'])->latest('id')->get()
            ->filter(fn ($a) => $this->check($user, $a)[0])->values();
    }
}
