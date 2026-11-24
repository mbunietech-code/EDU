<?php

namespace App\Hr\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person working with MbunieHub (employee, contractor, freelancer, intern,
 * volunteer or tutor). Prod table finance_staff; staff_number is the unique
 * person ID (Mhub-001 style, as in prod).
 */
class Person extends HrModel
{
    use SoftDeletes;

    public const STATUSES = ['active' => 'Active', 'probation' => 'On probation', 'on_leave' => 'On leave', 'suspended' => 'Suspended', 'exited' => 'Exited'];

    protected $table = 'finance_staff';

    protected $casts = ['date_of_birth' => 'date', 'hire_date' => 'date', 'engagement_end_date' => 'date', 'basic_salary' => 'decimal:2', 'allowances' => 'decimal:2'];

    protected $hidden = ['basic_salary', 'allowances', 'bank_account_number', 'national_id', 'tax_number', 'pension_number'];

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->middle_name ? $this->middle_name.' ' : '').$this->last_name);
    }

    public function getNameAttribute(): string
    {
        return $this->fullName();
    }

    public function workerTypeLabel(): string
    {
        return config('hr.worker_types.'.$this->worker_type, ucfirst((string) $this->worker_type));
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class, 'finance_department_id'); }
    public function position(): BelongsTo { return $this->belongsTo(Position::class, 'finance_position_id'); }
    public function manager(): BelongsTo { return $this->belongsTo(self::class, 'manager_staff_id'); }
    public function team(): BelongsTo { return $this->belongsTo(Team::class, 'hr_team_id'); }
    public function payGroup(): BelongsTo { return $this->belongsTo(PayGroup::class, 'pay_group_id'); }
    public function reports(): HasMany { return $this->hasMany(self::class, 'manager_staff_id'); }
    public function contracts(): HasMany { return $this->hasMany(Contract::class, 'finance_staff_id')->latest('start_date'); }
    public function documents(): HasMany { return $this->hasMany(Document::class, 'staff_id')->latest('id'); }
    public function leaveBalances(): HasMany { return $this->hasMany(LeaveBalance::class, 'staff_id'); }
    public function leaveRequests(): HasMany { return $this->hasMany(LeaveRequest::class, 'staff_id')->latest('starts_on'); }
    public function attendance(): HasMany { return $this->hasMany(Attendance::class, 'staff_id')->latest('date'); }
    public function assignments(): HasMany { return $this->hasMany(AssetAssignment::class, 'staff_id')->latest('assigned_on'); }
    public function goals(): HasMany { return $this->hasMany(Goal::class, 'staff_id'); }
    public function trainings(): HasMany { return $this->hasMany(TrainingEnrollment::class, 'staff_id'); }
    public function certificates(): HasMany { return $this->hasMany(Certificate::class, 'staff_id'); }
    public function skills(): HasMany { return $this->hasMany(StaffSkill::class, 'staff_id'); }
    public function benefits(): HasMany { return $this->hasMany(BenefitEnrollment::class, 'staff_id'); }

    /** People the user may see: HR all; line manager own team + self; staff self. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->hrCan('hr.people.view')) {
            return $q;
        }
        $ids = $user->teamStaffIds();
        if ($me = $user->person) {
            $ids[] = $me->id;
        }

        return $q->whereIn('finance_staff.id', $ids ?: [0]);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereIn('status', ['active', 'probation', 'on_leave']);
    }

    /** True if $candidate is somewhere above this person in the reporting chain. */
    public function wouldCreateCycle(?int $candidateManagerId): bool
    {
        $seen = [$this->id];
        $current = $candidateManagerId;
        while ($current) {
            if (in_array($current, $seen, true)) {
                return true;
            }
            $seen[] = $current;
            $current = self::withTrashed()->whereKey($current)->value('manager_staff_id');
        }

        return false;
    }
}
