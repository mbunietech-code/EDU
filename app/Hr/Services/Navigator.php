<?php

namespace App\Hr\Services;

use App\Hr\Models\Announcement;
use App\Hr\Models\Certificate;
use App\Hr\Models\Contract;
use App\Hr\Models\ExitTask;
use App\Hr\Models\Message;
use App\Hr\Models\OnboardingTask;
use App\Hr\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Navbar counters, "my tasks" and alerts (blueprint navbar functions 05–08). */
class Navigator
{
    public function badges(User $user): array
    {
        return Cache::remember('hr.badges.'.$user->id, 20, fn () => [
            'approvals' => app(ApprovalService::class)->inbox($user)->count(),
            'tasks' => count($this->tasks($user)),
            'messages' => Message::where('to_user_id', $user->id)->whereNull('read_at')->count(),
            'alerts' => $this->alerts($user),
        ]);
    }

    /** @return list<array{title:string, meta:string, url:string}> */
    public function tasks(User $user): array
    {
        $out = [];
        $owner = $user->hrCan('hr.onboarding') ? ['hr', 'it', 'manager'] : [];
        $q = OnboardingTask::with('onboarding.staff')->where('status', '!=', 'completed')
            ->where(fn ($w) => $w->where('assignee_user_id', $user->id)->orWhereIn('owner', $owner)
                ->orWhere(fn ($m) => $m->where('owner', 'manager')->whereHas('onboarding', fn ($o) => $o->whereIn('staff_id', $user->teamStaffIds() ?: [0]))))
            ->whereHas('onboarding', fn ($o) => $o->where('status', 'in_progress'))->orderBy('due_on')->take(15)->get();
        foreach ($q as $t) {
            $out[] = ['title' => $t->title, 'meta' => 'Onboarding · '.$t->onboarding->staff?->fullName().' · due '.hr_date($t->due_on), 'url' => route('hr.onboarding.show', $t->onboarding_id)];
        }
        if ($user->hrCan('hr.offboarding')) {
            foreach (ExitTask::where('status', 'pending')->take(10)->get() as $t) {
                $out[] = ['title' => $t->title, 'meta' => 'Exit clearance · '.strtoupper($t->area), 'url' => route('hr.offboarding.show', $t->exit_case_id)];
            }
        }
        foreach (Review::with(['cycle', 'staff'])->where('status', '!=', 'completed')->whereHas('cycle', fn ($c) => $c->where('status', 'open'))
            ->where(fn ($r) => $r->where('reviewer_user_id', $user->id)->orWhere('staff_id', $user->person?->id ?? 0))->take(10)->get() as $r) {
            $out[] = ['title' => ((int) $r->staff_id === (int) $user->person?->id ? 'Self-review' : 'Review '.$r->staff?->fullName()), 'meta' => $r->cycle->name.' · due '.hr_date($r->cycle->review_due_on), 'url' => route('hr.performance.index', ['tab' => 'reviews'])];
        }

        return $out;
    }

    /** @return list<array{level:string,title:string,url:string}> */
    public function alerts(User $user): array
    {
        $a = [];
        if ($user->hrCan('hr.documents')) {
            $n = Contract::where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addDays(30)])->count();
            if ($n) {
                $a[] = ['level' => 'warning', 'title' => "{$n} contract(s) expiring within 30 days", 'url' => route('hr.documents.index', ['tab' => 'expiry'])];
            }
        }
        if ($user->hrCan('hr.training.manage')) {
            $n = Certificate::whereNotNull('expires_on')->whereBetween('expires_on', [today(), today()->addDays(60)])->count();
            if ($n) {
                $a[] = ['level' => 'info', 'title' => "{$n} certificate(s) expiring within 60 days", 'url' => route('hr.training.index', ['tab' => 'certificates'])];
            }
        }
        if ($p = $user->person) {
            $unack = Announcement::where('status', 'published')->where('requires_ack', true)
                ->whereDoesntHave('reads', fn ($r) => $r->where('staff_id', $p->id)->whereNotNull('acknowledged_at'))->count();
            if ($unack) {
                $a[] = ['level' => 'info', 'title' => "{$unack} announcement(s) need your acknowledgment", 'url' => route('hr.announcements.index')];
            }
        }

        return $a;
    }
}
