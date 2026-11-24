<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Certificate;
use App\Hr\Models\Feedback;
use App\Hr\Models\Goal;
use App\Hr\Models\HrCase;
use App\Hr\Models\Person;
use App\Hr\Models\Review;
use App\Hr\Models\ReviewCycle;
use App\Hr\Models\StaffSkill;
use App\Hr\Models\TrainingEnrollment;
use App\Hr\Models\TrainingProgram;
use App\Hr\Services\GrowthService;
use App\Hr\Services\OperationsService;
use App\Hr\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GrowthController extends Controller
{
    private function visibleStaffIds(): ?array
    {
        $u = auth()->user();
        if ($u->hrCan('hr.performance.manage')) {
            return null;
        }

        return array_merge($u->teamStaffIds(), $u->person ? [$u->person->id] : []);
    }

    public function performance(Request $request)
    {
        $tab = $request->input('tab', 'goals');
        $ids = $this->visibleStaffIds();
        $scope = fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('staff_id', $ids ?: [0]));
        $goals = $scope(Goal::with(['staff', 'cycle']))->latest('id')->get();
        $cycles = ReviewCycle::withCount(['reviews', 'reviews as done_count' => fn ($q) => $q->where('status', 'completed')])->latest('starts_on')->get();
        $reviews = $scope(Review::with(['staff', 'cycle', 'reviewer']))->latest('id')->get();
        $feedback = Feedback::with(['about', 'fromUser', 'requester'])->where(fn ($q) => $q->where('from_user_id', auth()->id())->orWhere('requested_by', auth()->id())
            ->when($ids === null, fn ($w) => $w->orWhereNotNull('id'))->when($ids, fn ($w) => $w->orWhereIn('about_staff_id', $ids)))->latest('id')->take(30)->get();
        $stats = ['due' => $scope(Review::query())->where('status', '!=', 'completed')->whereHas('cycle', fn ($c) => $c->where('status', 'open')->whereDate('review_due_on', '<=', today()->addDays(14)))->count(),
            'onTrack' => $goals->count() ? round($goals->where('status', 'on_track')->count() / $goals->count() * 100) : 0,
            'feedback' => Feedback::where('from_user_id', auth()->id())->where('status', 'requested')->count()];

        return view('hr.performance.index', compact('tab', 'goals', 'cycles', 'reviews', 'feedback', 'stats') + [
            'peopleOptions' => $this->peopleOptions(), 'users' => User::orderBy('name')->get()->filter->hasHrAccess()->pluck('name', 'id')->all(),
            'cycleOptions' => ReviewCycle::where('status', 'open')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeGoal(Request $request)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'cycle_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:200'],
            'kpi' => ['nullable', 'string', 'max:200'], 'weight' => ['nullable', 'integer', 'min:0', 'max:100'], 'due_on' => ['nullable', 'date']]);
        $this->assertCanActOn((int) $data['staff_id'], 'hr.performance.manage');
        $g = Goal::create($data + ['created_by' => auth()->id(), 'status' => 'on_track']);
        Audit::log('performance.goal', $g, 'Goal set: '.$g->title);

        return $this->done('Goal saved.');
    }

    public function updateGoal(Request $request, Goal $goal)
    {
        $this->assertCanActOn($goal->staff_id, 'hr.performance.manage');
        $before = $goal->only(['progress', 'status']);
        $goal->update($request->validate(['progress' => ['required', 'integer', 'min:0', 'max:100'], 'status' => ['required', 'in:on_track,at_risk,off_track,done']]));
        Audit::log('performance.goal_progress', $goal, "Goal progress {$goal->progress}%", ['before' => $before]);

        return $this->done('Progress updated.');
    }

    public function review(Request $request, Review $review, GrowthService $svc)
    {
        abort_unless($svc->canSee($request->user(), $review->staff_id), 403);
        $svc->saveReview($review, $request->user(), $request->validate(['self_score' => ['nullable', 'integer', 'min:1', 'max:5'], 'self_comment' => ['nullable', 'string', 'max:3000'],
            'manager_score' => ['nullable', 'integer', 'min:1', 'max:5'], 'manager_comment' => ['nullable', 'string', 'max:3000'], 'complete' => ['nullable', 'boolean']]));

        return $this->done('Review saved.');
    }

    public function requestFeedback(Request $request)
    {
        $data = $request->validate(['about_staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'from_user_id' => ['required', 'integer', 'exists:users,id']]);
        $this->assertCanActOn((int) $data['about_staff_id'], 'hr.performance.manage');
        Feedback::create($data + ['requested_by' => auth()->id(), 'status' => 'requested']);

        return $this->done('Feedback requested.');
    }

    public function giveFeedback(Request $request, Feedback $feedback)
    {
        abort_unless((int) $feedback->from_user_id === (int) auth()->id(), 403);
        $feedback->update($request->validate(['body' => ['required', 'string', 'max:3000']]) + ['status' => 'given']);

        return $this->done('Thank you, feedback saved.');
    }

    public function storeCycle(Request $request, GrowthService $svc)
    {
        $svc->startCycle($request->validate(['name' => ['required', 'string', 'max:120'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on'], 'review_due_on' => ['required', 'date']]));

        return $this->done('Review cycle started: a review was created for every eligible person.');
    }

    public function closeCycle(ReviewCycle $cycle, GrowthService $svc)
    {
        $svc->closeCycle($cycle);

        return $this->done('Cycle closed.');
    }

    public function training(Request $request)
    {
        $tab = $request->input('tab', 'programs');
        $u = $request->user();
        $me = $u->person;
        $manage = $u->hrCan('hr.training.manage');
        $programs = TrainingProgram::withCount(['enrollments', 'enrollments as done_count' => fn ($q) => $q->where('status', 'completed')])->where('is_active', true)->orderBy('due_on')->get();
        $enrollments = TrainingEnrollment::with(['program', 'staff'])->when(! $manage, fn ($q) => $q->where('staff_id', $me?->id ?? 0))->latest('id')->get();
        $certs = Certificate::with('staff')->when(! $manage, fn ($q) => $q->where('staff_id', $me?->id ?? 0))->orderBy('expires_on')->get();
        $skills = StaffSkill::with('staff')->when(! $manage, fn ($q) => $q->where('staff_id', $me?->id ?? 0))->get();

        return view('hr.training.index', compact('tab', 'programs', 'enrollments', 'certs', 'skills', 'manage') + ['peopleOptions' => $manage ? $this->peopleOptions() : []]);
    }

    public function storeProgram(Request $request, GrowthService $svc)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'category' => ['required', 'string', 'max:40'], 'level' => ['required', 'in:mandatory,recommended,optional'],
            'mandatory_for' => ['nullable', 'array'], 'mandatory_for.*' => [Rule::in(array_keys(config('hr.worker_types')))], 'due_on' => ['nullable', 'date'], 'provider' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000']]);
        $p = TrainingProgram::create($data + ['mandatory_for' => $data['mandatory_for'] ?? null]);
        $n = $svc->enrollMandatory($p);
        Audit::log('training.program', $p, 'Program created: '.$p->title);

        return $this->done('Program saved'.($n ? " and {$n} person(s) auto-enrolled (mandatory)." : '.'));
    }

    public function enroll(Request $request, TrainingProgram $program, GrowthService $svc)
    {
        $data = $request->validate(['staff_ids' => ['required', 'array', 'min:1'], 'staff_ids.*' => ['integer', 'exists:finance_staff,id']]);
        $n = $svc->enrollTraining($program, $data['staff_ids']);

        return $this->done("{$n} enrolled.");
    }

    public function completeTraining(Request $request, TrainingEnrollment $enrollment)
    {
        $enrollment->update($request->validate(['status' => ['required', 'in:enrolled,in_progress,completed,dropped'], 'score' => ['nullable', 'integer', 'min:0', 'max:100']])
            + ['completed_on' => $request->input('status') === 'completed' ? today() : null]);
        Audit::log('training.completion', $enrollment, 'Training status: '.$enrollment->status);

        return $this->done('Updated.');
    }

    public function storeCertificate(Request $request)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'name' => ['required', 'string', 'max:150'], 'issuer' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'], 'file' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png']]);
        $path = $request->file('file')?->store('hr/certificates', 'local');
        unset($data['file']);
        Certificate::create($data + ['path' => $path]);

        return $this->done('Certificate saved.');
    }

    public function storeSkill(Request $request)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'skill' => ['required', 'string', 'max:80'], 'level' => ['required', 'integer', 'min:1', 'max:5']]);
        StaffSkill::updateOrCreate(['staff_id' => $data['staff_id'], 'skill' => $data['skill']], ['level' => $data['level']]);

        return $this->done('Skill saved.');
    }

    public function cases(Request $request, OperationsService $ops)
    {
        $u = $request->user();
        $cases = HrCase::with(['owner', 'subject'])->latest('id')->get()->filter(fn ($c) => $ops->canSeeCase($u, $c))->values();
        Audit::log('case.list_viewed', null, 'Case register viewed');

        return view('hr.cases.index', ['cases' => $cases, 'peopleOptions' => $this->peopleOptions(false),
            'officers' => User::orderBy('name')->get()->filter(fn ($x) => $x->hrCan('hr.cases'))->pluck('name', 'id')->all()]);
    }

    public function openCase(Request $request, OperationsService $ops)
    {
        $c = $ops->openCase($request->validate(['category' => ['required', 'in:grievance,discipline,welfare'], 'priority' => ['required', 'in:low,medium,high'],
            'subject_staff_id' => ['nullable', 'integer', 'exists:finance_staff,id'], 'summary' => ['required', 'string', 'max:5000'], 'owner_user_id' => ['nullable', 'integer'], 'due_on' => ['nullable', 'date']]));

        return $this->done("Case {$c->code} opened.", route('hr.cases.show', $c));
    }

    public function showCase(Request $request, HrCase $case, OperationsService $ops)
    {
        abort_unless($ops->canSeeCase($request->user(), $case), 403, 'Restricted: case owners only.');
        Audit::log('case.viewed', $case, "Case {$case->code} viewed");

        return view('hr.cases.show', ['case' => $case->load(['notes.user', 'owner', 'investigator', 'subject']),
            'officers' => User::orderBy('name')->get()->filter(fn ($x) => $x->hrCan('hr.cases'))->pluck('name', 'id')->all()]);
    }

    public function caseNote(Request $request, HrCase $case, OperationsService $ops)
    {
        abort_unless($ops->canSeeCase($request->user(), $case), 403);
        $ops->addCaseNote($case, $request->validate(['note' => ['required', 'string', 'max:5000']])['note']);

        return $this->done('Note added.');
    }

    public function assignCase(Request $request, HrCase $case, OperationsService $ops)
    {
        abort_unless($ops->canSeeCase($request->user(), $case), 403);
        $case->update($request->validate(['investigator_user_id' => ['required', 'integer', 'exists:users,id']]) + ['status' => 'review']);
        Audit::log('case.assigned', $case, "Investigator assigned to {$case->code}");

        return $this->done('Investigator assigned.');
    }

    public function closeCase(Request $request, HrCase $case, OperationsService $ops)
    {
        abort_unless($ops->canSeeCase($request->user(), $case), 403);
        $case->update($request->validate(['resolution' => ['required', 'string', 'max:5000']]) + ['status' => 'closed', 'closed_at' => now()]);
        Audit::log('case.closed', $case, "Case {$case->code} closed");

        return $this->done('Case closed.');
    }
}
