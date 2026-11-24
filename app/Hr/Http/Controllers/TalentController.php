<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Applicant;
use App\Hr\Models\Interview;
use App\Hr\Models\Onboarding;
use App\Hr\Models\OnboardingTask;
use App\Hr\Models\OnboardingTemplate;
use App\Hr\Models\OnboardingTemplateTask;
use App\Hr\Models\Person;
use App\Hr\Models\Position;
use App\Hr\Models\Vacancy;
use App\Hr\Services\TalentService;
use App\Hr\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TalentController extends Controller
{
    public function recruitment(Request $request)
    {
        $tab = $request->input('tab', 'pipeline');
        $vacancyId = $request->integer('vacancy') ?: null;
        $vacancies = Vacancy::with('department')->withCount('applicants')->latest('id')->get();
        $applicants = Applicant::with('vacancy')->when($vacancyId, fn ($q) => $q->where('vacancy_id', $vacancyId))->latest('updated_at')->get();
        $interviews = Interview::with('applicant.vacancy')->whereDate('scheduled_at', '>=', today()->subDays(7))->orderBy('scheduled_at')->get();

        return view('hr.recruitment.index', compact('tab', 'vacancies', 'applicants', 'interviews', 'vacancyId') + [
            'stages' => TalentService::STAGES, 'departments' => $this->departments(), 'positions' => Position::orderBy('name')->pluck('name', 'id')->all(),
            'managers' => User::orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function storeVacancy(Request $request, TalentService $svc)
    {
        $v = $svc->saveVacancy($this->vacancyData($request));

        return $this->done("Vacancy {$v->code} created.", route('hr.recruitment.index', ['tab' => 'vacancies']));
    }

    public function updateVacancy(Request $request, Vacancy $vacancy, TalentService $svc)
    {
        $svc->saveVacancy($this->vacancyData($request) + ['status' => $request->input('status', $vacancy->status)], $vacancy);

        return $this->done('Vacancy updated.');
    }

    public function storeApplicant(Request $request, Vacancy $vacancy, TalentService $svc)
    {
        $svc->addApplicant($vacancy, $request->validate(['name' => ['required', 'string', 'max:150'], 'email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:40'], 'source' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:2000']]));

        return $this->done('Applicant added.');
    }

    public function applicant(Applicant $applicant)
    {
        $applicant->load(['vacancy', 'interviews']);
        Audit::log('recruit.applicant_viewed', $applicant, "Applicant {$applicant->code} viewed");

        return view('hr.recruitment.applicant', ['a' => $applicant, 'stages' => TalentService::STAGES]);
    }

    public function move(Request $request, Applicant $applicant, TalentService $svc)
    {
        $data = $request->validate(['stage' => ['required', Rule::in(['applied', 'screening', 'interview', 'offer', 'rejected'])], 'note' => ['nullable', 'string', 'max:500']]);
        $svc->move($applicant, $data['stage'], $data['note'] ?? null);

        return $this->done('Applicant moved to '.$data['stage'].'.');
    }

    public function interview(Request $request, Applicant $applicant, TalentService $svc)
    {
        $svc->scheduleInterview($applicant, $request->validate(['scheduled_at' => ['required', 'date', 'after:now'], 'panel' => ['nullable', 'string', 'max:255'], 'mode' => ['required', 'in:in_person,video,phone']]));

        return $this->done('Interview scheduled and added to the HR calendar.');
    }

    public function interviewOutcome(Request $request, Interview $interview)
    {
        $interview->update($request->validate(['outcome' => ['required', 'in:passed,failed,no_show'], 'notes' => ['nullable', 'string', 'max:2000']]));
        Audit::log('recruit.interview_outcome', $interview->applicant, 'Interview outcome: '.$interview->outcome);

        return $this->done('Outcome recorded.');
    }

    public function offer(Request $request, Applicant $applicant, TalentService $svc)
    {
        $svc->sendOffer($applicant, $request->validate(['offer_salary' => ['required', 'numeric', 'min:0'], 'offer_start_date' => ['required', 'date', 'after_or_equal:today']]));

        return $this->done('Offer recorded as sent. Share the letter with the applicant; no email is sent from here.');
    }

    public function accept(Applicant $applicant, TalentService $svc)
    {
        $p = $svc->acceptOffer($applicant);

        return $this->done("Hired: {$p->fullName()} ({$p->staff_number}). Onboarding started.", route('hr.people.show', $p));
    }

    public function onboarding(Request $request)
    {
        $tab = $request->input('tab', 'joiners');
        $list = Onboarding::with(['staff', 'tasks'])->when($tab === 'joiners', fn ($q) => $q->where('status', 'in_progress'))
            ->when($tab === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->when($tab === 'probation', fn ($q) => $q->whereNotNull('probation_end_date')->whereNull('probation_outcome'))->latest('start_date')->get();
        $stats = ['active' => Onboarding::where('status', 'in_progress')->count(), 'dueWeek' => OnboardingTask::where('status', '!=', 'completed')->whereBetween('due_on', [today(), today()->addDays(7)])->count(),
            'completed' => Onboarding::where('status', 'completed')->whereMonth('completed_at', today()->month)->count(),
            'probation' => Onboarding::whereNull('probation_outcome')->whereNotNull('probation_end_date')->whereDate('probation_end_date', '<=', today()->addDays(30))->count()];
        $templates = OnboardingTemplate::with('tasks')->get();
        $tasks = $tab === 'tasks' ? OnboardingTask::with('onboarding.staff')->where('status', '!=', 'completed')->whereHas('onboarding', fn ($q) => $q->where('status', 'in_progress'))->orderBy('due_on')->get() : collect();

        return view('hr.onboarding.index', compact('tab', 'list', 'stats', 'templates', 'tasks') + [
            'peopleOptions' => Person::active()->orderBy('first_name')->get()->mapWithKeys(fn ($p) => [$p->id => $p->fullName()])->all(),
        ]);
    }

    public function startOnboarding(Request $request, TalentService $svc)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'template_id' => ['nullable', 'integer', 'exists:hr_onboarding_templates,id']]);
        $o = $svc->startOnboarding(Person::findOrFail($data['staff_id']), $data['template_id'] ?? null);

        return $this->done('Onboarding started.', route('hr.onboarding.show', $o));
    }

    public function showOnboarding(Onboarding $onboarding)
    {
        return view('hr.onboarding.show', ['o' => $onboarding->load(['staff', 'tasks.completer', 'template'])]);
    }

    public function task(Request $request, OnboardingTask $task, TalentService $svc)
    {
        $svc->completeTask($task, $request->validate(['status' => ['required', 'in:pending,in_progress,completed']])['status']);

        return $this->done('Task updated.');
    }

    public function addTask(Request $request, Onboarding $onboarding)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'owner' => ['required', 'in:hr,manager,it,new_joiner'], 'due_on' => ['nullable', 'date'], 'mandatory' => ['nullable', 'boolean']]);
        OnboardingTask::create($data + ['onboarding_id' => $onboarding->id, 'mandatory' => $request->boolean('mandatory'), 'status' => 'pending']);

        return $this->done('Task added.');
    }

    public function complete(Onboarding $onboarding, TalentService $svc)
    {
        $svc->completeOnboarding($onboarding);

        return $this->done('Onboarding completed.');
    }

    public function probation(Request $request, Onboarding $onboarding, TalentService $svc)
    {
        $data = $request->validate(['outcome' => ['required', 'in:confirmed,extended,not_confirmed'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $svc->probationOutcome($onboarding, $data['outcome'], $data['notes'] ?? null);

        return $this->done('Probation outcome recorded.'.($data['outcome'] === 'not_confirmed' ? ' Start an exit case from Offboarding if the engagement ends.' : ''));
    }

    public function storeTemplate(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'worker_type' => ['required', Rule::in(array_keys(config('hr.worker_types')))], 'tasks' => ['required', 'string', 'max:3000']]);
        $t = OnboardingTemplate::create(['name' => $data['name'], 'worker_type' => $data['worker_type']]);
        foreach (array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $data['tasks'])))) as $i => $line) {
            [$title, $owner] = array_pad(array_map('trim', explode('|', $line)), 2, 'hr');
            OnboardingTemplateTask::create(['template_id' => $t->id, 'title' => $title, 'owner' => in_array($owner, ['hr', 'manager', 'it', 'new_joiner'], true) ? $owner : 'hr', 'due_days' => 2 + $i, 'sort' => $i]);
        }
        Audit::log('onboarding.template', $t, 'Onboarding template saved: '.$t->name);

        return $this->done('Template saved.');
    }

    private function vacancyData(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:150'], 'finance_department_id' => ['nullable', 'integer'], 'finance_position_id' => ['nullable', 'integer'],
            'worker_type' => ['required', Rule::in(array_keys(config('hr.worker_types')))], 'openings' => ['required', 'integer', 'min:1', 'max:50'],
            'closes_on' => ['nullable', 'date'], 'description' => ['nullable', 'string', 'max:5000'], 'hiring_manager_user_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:open,on_hold,closed,filled']]);
    }
}
