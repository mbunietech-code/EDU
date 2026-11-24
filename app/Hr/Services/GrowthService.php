<?php

namespace App\Hr\Services;

use App\Hr\Models\BenefitEnrollment;
use App\Hr\Models\BenefitPlan;
use App\Hr\Models\Goal;
use App\Hr\Models\Person;
use App\Hr\Models\Review;
use App\Hr\Models\ReviewCycle;
use App\Hr\Models\TrainingEnrollment;
use App\Hr\Models\TrainingProgram;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Models\User;

/** Benefits (12), performance (13), training (14). */
class GrowthService
{
    public function enroll(BenefitPlan $plan, Person $p, string $startsOn): BenefitEnrollment
    {
        if ($plan->worker_types && ! in_array($p->worker_type, $plan->worker_types, true)) {
            throw new HrException("{$plan->name} is not available for ".strtolower($p->workerTypeLabel()).'s.');
        }
        if (BenefitEnrollment::where('plan_id', $plan->id)->where('staff_id', $p->id)->where('status', 'active')->exists()) {
            throw new HrException($p->fullName().' is already enrolled.');
        }
        $e = BenefitEnrollment::create(['plan_id' => $plan->id, 'staff_id' => $p->id, 'starts_on' => $startsOn, 'status' => 'active', 'created_by' => auth()->id()]);
        Audit::log('benefit.enrolled', $e, "{$p->fullName()} enrolled in {$plan->name}");

        return $e;
    }

    /** Can $user see the performance data of $staffId? Staff own; manager team; HR all. */
    public function canSee(User $user, int $staffId): bool
    {
        return $user->hrCan('hr.performance.manage') || (int) $user->person?->id === $staffId || in_array($staffId, $user->teamStaffIds(), true);
    }

    public function startCycle(array $data): ReviewCycle
    {
        $c = ReviewCycle::create($data + ['status' => 'open']);
        foreach (Person::active()->whereIn('worker_type', ['employee', 'contractor', 'intern'])->get() as $p) {
            Review::firstOrCreate(['cycle_id' => $c->id, 'staff_id' => $p->id], ['reviewer_user_id' => $p->manager?->user_id, 'status' => 'pending']);
        }
        Audit::log('performance.cycle_started', $c, "Review cycle {$c->name} started");

        return $c;
    }

    public function saveReview(Review $r, User $user, array $data): void
    {
        if ($r->status === 'completed') {
            throw new HrException('This review is closed.');
        }
        $isSelf = (int) $user->person?->id === (int) $r->staff_id;
        $isManager = (int) $r->reviewer_user_id === (int) $user->id || $user->hrCan('hr.performance.manage');
        if (! $isSelf && ! $isManager) {
            throw new HrException('You cannot edit this review.');
        }
        $before = $r->only(['self_score', 'manager_score']);
        if ($isSelf) {
            $r->fill(['self_score' => $data['self_score'] ?? $r->self_score, 'self_comment' => $data['self_comment'] ?? $r->self_comment, 'status' => 'self_done']);
        } else {
            $r->fill(['manager_score' => $data['manager_score'] ?? $r->manager_score, 'manager_comment' => $data['manager_comment'] ?? $r->manager_comment]);
            if (! empty($data['complete'])) {
                $r->fill(['status' => 'completed', 'completed_at' => now()]);
            }
        }
        $r->save();
        Audit::log('performance.review', $r, 'Review updated for staff #'.$r->staff_id, ['before' => $before]);
    }

    public function closeCycle(ReviewCycle $c): void
    {
        $open = $c->reviews()->where('status', '!=', 'completed')->count();
        $c->update(['status' => 'closed']);
        Audit::log('performance.cycle_closed', $c, "Cycle {$c->name} closed ({$open} review(s) not completed)");
    }

    public function enrollTraining(TrainingProgram $p, array $staffIds): int
    {
        $n = 0;
        foreach ($staffIds as $id) {
            $e = TrainingEnrollment::firstOrCreate(['program_id' => $p->id, 'staff_id' => $id], ['status' => 'enrolled']);
            $n += $e->wasRecentlyCreated ? 1 : 0;
        }
        Audit::log('training.enrolled', $p, "{$n} person(s) enrolled in {$p->title}");

        return $n;
    }

    /** Enrol everyone whose worker type makes the program mandatory. */
    public function enrollMandatory(TrainingProgram $p): int
    {
        if (! $p->mandatory_for) {
            return 0;
        }

        return $this->enrollTraining($p, Person::active()->whereIn('worker_type', $p->mandatory_for)->pluck('id')->all());
    }
}
