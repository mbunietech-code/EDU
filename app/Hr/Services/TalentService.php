<?php

namespace App\Hr\Services;

use App\Hr\Models\Applicant;
use App\Hr\Models\Event;
use App\Hr\Models\Interview;
use App\Hr\Models\Onboarding;
use App\Hr\Models\OnboardingTask;
use App\Hr\Models\OnboardingTemplate;
use App\Hr\Models\Person;
use App\Hr\Models\Vacancy;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\HrSettings;
use App\Hr\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Recruitment (module 05) and onboarding & probation (module 06). */
class TalentService
{
    public const STAGES = ['applied' => 'Applied', 'screening' => 'Screening', 'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired', 'rejected' => 'Rejected'];

    public function __construct(private PeopleService $people)
    {
    }

    public function saveVacancy(array $data, ?Vacancy $v = null): Vacancy
    {
        $v ??= new Vacancy(['code' => Numbering::next('VAC'), 'created_by' => auth()->id(), 'status' => 'open']);
        $v->fill(array_intersect_key($data, array_flip(['title', 'finance_department_id', 'finance_position_id', 'worker_type', 'openings', 'closes_on', 'description', 'status', 'hiring_manager_user_id'])))->save();
        Audit::log('recruit.vacancy_saved', $v, "Vacancy {$v->code}: {$v->title}");

        return $v;
    }

    public function addApplicant(Vacancy $v, array $data): Applicant
    {
        if ($v->status !== 'open') {
            throw new HrException('This vacancy is not open.');
        }
        if (! empty($data['email']) && Applicant::where('vacancy_id', $v->id)->where('email', $data['email'])->exists()) {
            throw new HrException('This person already applied for the vacancy.');
        }
        $a = Applicant::create(['code' => Numbering::next('APP'), 'vacancy_id' => $v->id, 'name' => $data['name'], 'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null, 'source' => $data['source'] ?? null, 'notes' => $data['notes'] ?? null, 'stage' => 'applied',
            'retain_until' => today()->addMonths((int) HrSettings::get('applicant_retention_months'))]);
        Audit::log('recruit.applicant_added', $a, "Applicant {$a->code} added to {$v->code}");

        return $a;
    }

    public function move(Applicant $a, string $stage, ?string $note = null): void
    {
        if (! isset(self::STAGES[$stage]) || $stage === 'hired') {
            throw new HrException('Use “Accept offer” to hire.');
        }
        if (in_array($a->stage, ['hired'], true)) {
            throw new HrException('Hired applicants cannot be moved.');
        }
        $before = $a->stage;
        $a->update(['stage' => $stage, 'notes' => $note ? trim(($a->notes ?? '')."\n".now()->format('d M').": {$note}") : $a->notes]);
        Audit::log('recruit.stage', $a, "Applicant {$a->code}: {$before} → {$stage}".($note ? " ({$note})" : ''));
    }

    public function scheduleInterview(Applicant $a, array $data): Interview
    {
        return DB::transaction(function () use ($a, $data) {
            $i = Interview::create(['applicant_id' => $a->id, 'scheduled_at' => $data['scheduled_at'], 'panel' => $data['panel'] ?? null,
                'mode' => $data['mode'] ?? 'in_person', 'created_by' => auth()->id()]);
            Event::create(['title' => 'Interview: '.$a->code.' · '.$a->vacancy->title, 'type' => 'interview', 'starts_on' => Carbon::parse($i->scheduled_at)->toDateString(),
                'time_label' => Carbon::parse($i->scheduled_at)->format('H:i'), 'visibility' => 'hr', 'created_by' => auth()->id()]);
            if (in_array($a->stage, ['applied', 'screening'], true)) {
                $a->update(['stage' => 'interview']);
            }
            Audit::log('recruit.interview', $a, "Interview scheduled for {$a->code}");

            return $i;
        });
    }

    public function sendOffer(Applicant $a, array $data): void
    {
        if (! in_array($a->stage, ['interview', 'offer'], true)) {
            throw new HrException('Interview the applicant before sending an offer.');
        }
        $a->update(['stage' => 'offer', 'offer_salary' => $data['offer_salary'], 'offer_start_date' => $data['offer_start_date'], 'offer_status' => 'sent']);
        Audit::log('recruit.offer_sent', $a, "Offer recorded for {$a->code} (no email sent from the local build)");
    }

    /** Accepted offer → person record + onboarding, exactly once (no duplicates). */
    public function acceptOffer(Applicant $a): Person
    {
        if ($a->staff_id) {
            throw new HrException('This applicant was already hired.');
        }
        if ($a->offer_status !== 'sent') {
            throw new HrException('There is no open offer.');
        }

        return DB::transaction(function () use ($a) {
            $v = $a->vacancy;
            $parts = preg_split('/\s+/', trim($a->name));
            $person = $this->people->save([
                'first_name' => array_shift($parts), 'last_name' => $parts ? array_pop($parts) : '-', 'middle_name' => $parts ? implode(' ', $parts) : null,
                'email' => $a->email, 'phone' => $a->phone, 'worker_type' => $v->worker_type, 'finance_department_id' => $v->finance_department_id,
                'finance_position_id' => $v->finance_position_id, 'hire_date' => $a->offer_start_date, 'status' => 'probation',
            ]);
            $person->forceFill(['basic_salary' => $a->offer_salary ?? 0])->save();
            $a->update(['stage' => 'hired', 'offer_status' => 'accepted', 'staff_id' => $person->id]);
            $this->startOnboarding($person, null, $a->id);
            if ($v->applicants()->where('stage', 'hired')->count() >= $v->openings) {
                $v->update(['status' => 'filled']);
            }
            Audit::log('recruit.hired', $a, "Applicant {$a->code} hired as {$person->staff_number}");

            return $person;
        });
    }

    public function startOnboarding(Person $p, ?int $templateId = null, ?int $applicantId = null): Onboarding
    {
        if (Onboarding::where('staff_id', $p->id)->where('status', 'in_progress')->exists()) {
            throw new HrException($p->fullName().' already has onboarding in progress.');
        }
        $tpl = $templateId ? OnboardingTemplate::with('tasks')->find($templateId)
            : OnboardingTemplate::with('tasks')->where('worker_type', $p->worker_type)->where('is_active', true)->first();
        $start = $p->hire_date ?? today();

        return DB::transaction(function () use ($p, $tpl, $start, $applicantId) {
            $o = Onboarding::create(['staff_id' => $p->id, 'template_id' => $tpl?->id, 'applicant_id' => $applicantId, 'start_date' => $start,
                'due_date' => Carbon::parse($start)->addDays((int) ($tpl?->tasks->max('due_days') ?? 7)),
                'probation_end_date' => in_array($p->worker_type, ['employee', 'contractor'], true) ? Carbon::parse($start)->addMonths(6) : null,
                'status' => 'in_progress', 'created_by' => auth()->id()]);
            foreach ($tpl?->tasks ?? [] as $t) {
                OnboardingTask::create(['onboarding_id' => $o->id, 'title' => $t->title, 'owner' => $t->owner, 'mandatory' => $t->mandatory,
                    'due_on' => Carbon::parse($start)->addDays($t->due_days), 'status' => 'pending']);
            }
            if (! $tpl) {
                foreach (['Signed agreement', 'Identity / contact details', 'System access', 'Orientation session'] as $t) {
                    OnboardingTask::create(['onboarding_id' => $o->id, 'title' => $t, 'owner' => 'hr', 'mandatory' => true, 'due_on' => Carbon::parse($start)->addDays(3), 'status' => 'pending']);
                }
            }
            if ($o->probation_end_date) {
                Event::create(['title' => 'Probation review: '.$p->fullName(), 'type' => 'probation', 'starts_on' => $o->probation_end_date, 'visibility' => 'hr', 'staff_id' => $p->id]);
            }
            Audit::log('onboarding.started', $o, 'Onboarding started for '.$p->fullName());

            return $o;
        });
    }

    public function completeTask(OnboardingTask $t, string $status): void
    {
        $t->update(['status' => $status, 'completed_by' => $status === 'completed' ? auth()->id() : null, 'completed_at' => $status === 'completed' ? now() : null]);
        Audit::log('onboarding.task', $t->onboarding, "Onboarding task “{$t->title}”: {$status}");
    }

    public function completeOnboarding(Onboarding $o): void
    {
        $open = $o->tasks()->where('mandatory', true)->where('status', '!=', 'completed')->count();
        if ($open) {
            throw new HrException("{$open} mandatory task(s) are not completed yet.");
        }
        $o->update(['status' => 'completed', 'completed_at' => now()]);
        Audit::log('onboarding.completed', $o, 'Onboarding completed for '.$o->staff->fullName());
    }

    public function probationOutcome(Onboarding $o, string $outcome, ?string $notes): void
    {
        if (! in_array($outcome, ['confirmed', 'extended', 'not_confirmed'], true)) {
            throw new HrException('Unknown outcome.');
        }
        if ($outcome === 'confirmed' && $o->status !== 'completed') {
            throw new HrException('Complete onboarding before confirming probation.');
        }
        DB::transaction(function () use ($o, $outcome, $notes) {
            $o->update(['probation_outcome' => $outcome, 'probation_notes' => $notes, 'probation_reviewed_by' => auth()->id(),
                'probation_end_date' => $outcome === 'extended' ? Carbon::parse($o->probation_end_date ?? today())->addMonths(3) : $o->probation_end_date]);
            if ($outcome === 'confirmed') {
                $o->staff->update(['status' => 'active']);
            }
            Audit::log('onboarding.probation', $o, 'Probation '.$outcome.' for '.$o->staff->fullName());
        });
    }
}
