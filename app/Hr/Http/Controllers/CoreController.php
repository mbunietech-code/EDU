<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Announcement;
use App\Hr\Models\Approval;
use App\Hr\Models\Attendance;
use App\Hr\Models\Contract;
use App\Hr\Models\Document;
use App\Hr\Models\Event;
use App\Hr\Models\Interview;
use App\Hr\Models\LeaveRequest;
use App\Hr\Models\Message;
use App\Hr\Models\Onboarding;
use App\Hr\Models\PayrollItem;
use App\Hr\Models\Person;
use App\Hr\Models\PublicHoliday;
use App\Hr\Models\ShiftAssignment;
use App\Hr\Models\Vacancy;
use App\Hr\Services\ApprovalService;
use App\Hr\Services\LeaveService;
use App\Hr\Services\Navigator;
use App\Hr\Services\OperationsService;
use App\Hr\Services\PeopleService;
use App\Hr\Services\TimeService;
use App\Hr\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class CoreController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        if (! $user->hrCan('hr.people.view') && ! $user->hrCan('hr.reports') && ! $user->isLineManager()) {
            return redirect()->route('hr.me');
        }
        $dept = $request->integer('department') ?: null;
        $scope = fn ($q) => $q->visibleTo($user)->when($dept, fn ($w) => $w->where('finance_department_id', $dept));
        $people = $scope(Person::query())->active();
        $active = (clone $people)->count();
        $since = today()->subMonths(3);
        $newThisQuarter = $scope(Person::query())->whereDate('hire_date', '>=', $since)->count();
        $ids = (clone $people)->pluck('id');
        $present = Attendance::whereIn('staff_id', $ids)->whereDate('date', today())->whereIn('status', ['present', 'late'])->count();
        $scheduled = max(1, $active - Attendance::whereIn('staff_id', $ids)->whereDate('date', today())->where('status', 'leave')->count());
        $pendingLeave = LeaveRequest::whereIn('staff_id', $ids)->where('status', 'pending')->count();
        $expiring = Contract::whereIn('finance_staff_id', $ids)->where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addDays(30)])->count();
        $mix = (clone $people)->selectRaw('worker_type, COUNT(*) c')->groupBy('worker_type')->pluck('c', 'worker_type')->all();
        $trend = [];
        for ($w = 7; $w >= 0; $w--) {
            $s = today()->startOfWeek()->subWeeks($w);
            $days = Attendance::whereIn('staff_id', $ids)->whereBetween('date', [$s->toDateString(), $s->copy()->addDays(4)->toDateString()]);
            $total = (clone $days)->count();
            $trend[$s->format('d M')] = $total ? round((clone $days)->whereIn('status', ['present', 'late'])->count() / $total * 100) : null;
        }
        $approvals = app(ApprovalService::class)->inbox($user)->take(6);
        $events = Event::where('visibility', '!=', 'private')->whereBetween('starts_on', [today(), today()->addDays(14)])->orderBy('starts_on')->take(5)->get();

        return view('hr.dashboard', compact('active', 'newThisQuarter', 'present', 'scheduled', 'pendingLeave', 'expiring', 'mix', 'trend', 'approvals', 'events', 'dept')
            + ['departments' => $this->departments(), 'tasks' => array_slice(app(Navigator::class)->tasks($user), 0, 5)]);
    }

    public function export(Request $request)
    {
        $rows = [['Department', 'Worker type', 'Active people']];
        foreach (Person::visibleTo($request->user())->active()->with('department')->get()->groupBy(fn ($p) => ($p->department?->name ?? 'No department').'|'.$p->workerTypeLabel()) as $k => $g) {
            [$d, $t] = explode('|', $k);
            $rows[] = [$d, $t, $g->count() < 3 ? '<3' : $g->count()];
        }
        Audit::log('report.exported', null, 'Dashboard snapshot exported');

        return $this->csv('hr-snapshot-'.today()->toDateString().'.csv', $rows);
    }

    /** Month view of events, approved leave, interviews, contract expiries, birthdays, holidays (privacy-aware). */
    public function calendar(Request $request)
    {
        $user = $request->user();
        $month = $request->input('month') ? Carbon::createFromFormat('Y-m', $request->input('month'))->startOfMonth() : today()->startOfMonth();
        $from = $month->copy()->startOfWeek();
        $to = $month->copy()->endOfMonth()->endOfWeek();
        $type = $request->input('type');
        $isHr = $user->hrCan('hr.people.view');
        $items = collect();

        foreach (Event::whereBetween('starts_on', [$from, $to])->get() as $e) {
            if ($e->visibility === 'hr' && ! $isHr) {
                continue;
            }
            if ($e->visibility === 'private' && ! $isHr && (int) $user->person?->id !== (int) $e->staff_id) {
                continue;
            }
            $items->push(['date' => $e->starts_on, 'title' => $e->title, 'type' => $e->type, 'time' => $e->time_label]);
        }
        foreach (PublicHoliday::whereBetween('date', [$from, $to])->get() as $h) {
            $items->push(['date' => $h->date, 'title' => $h->name, 'type' => 'holiday', 'time' => null]);
        }
        foreach (LeaveRequest::with('staff')->where('status', 'approved')->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get() as $l) {
            for ($d = $l->starts_on->copy()->max($from); $d->lte($l->ends_on->copy()->min($to)); $d->addDay()) {
                // Reasons are never shown on the shared calendar.
                $items->push(['date' => $d->copy(), 'title' => ($l->staff?->first_name ?? 'Staff').' on leave', 'type' => 'leave', 'time' => null]);
            }
        }
        if ($isHr) {
            foreach (Contract::with('staff')->where('status', 'active')->whereBetween('end_date', [$from, $to])->get() as $c) {
                $items->push(['date' => $c->end_date, 'title' => 'Contract expiry · '.$c->staff?->fullName(), 'type' => 'contract', 'time' => null]);
            }
            foreach (Person::active()->whereNotNull('date_of_birth')->get() as $p) {
                $b = $p->date_of_birth->copy()->year($month->year);
                if ($b->between($from, $to)) {
                    $items->push(['date' => $b, 'title' => 'Birthday · '.$p->first_name, 'type' => 'birthday', 'time' => null]);
                }
            }
        }
        if ($type) {
            $items = $items->where('type', $type);
        }
        $byDay = $items->groupBy(fn ($i) => $i['date']->toDateString());
        $upcoming = $items->filter(fn ($i) => $i['date']->gte(today()))->sortBy(fn ($i) => $i['date']->format('Ymd'))->take(8);

        return view('hr.calendar', compact('month', 'from', 'to', 'byDay', 'upcoming', 'type'));
    }

    public function storeEvent(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'type' => ['required', 'in:event,meeting,review,training,holiday'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'], 'time_label' => ['nullable', 'string', 'max:40'],
            'visibility' => ['required', 'in:public,hr,private'], 'description' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($data['type'] === 'holiday') {
            PublicHoliday::updateOrCreate(['date' => $data['starts_on']], ['name' => $data['title']]);
        } else {
            Event::create($data + ['created_by' => $request->user()->id]);
        }
        Audit::log('calendar.event', null, 'Calendar item added: '.$data['title']);

        return $this->done('Added to the calendar.');
    }

    public function ics(Request $request)
    {
        $events = Event::where('visibility', 'public')->whereDate('starts_on', '>=', today()->subMonth())->get();
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//MbunieHub//HR//EN'];
        foreach ($events as $e) {
            $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:hr-'.$e->id.'@mbuniehub', 'DTSTART;VALUE=DATE:'.$e->starts_on->format('Ymd'), 'SUMMARY:'.addcslashes($e->title, ',;'), 'END:VEVENT']);
        }
        foreach (PublicHoliday::whereDate('date', '>=', today()->subMonth())->get() as $h) {
            $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:hol-'.$h->id.'@mbuniehub', 'DTSTART;VALUE=DATE:'.$h->date->format('Ymd'), 'SUMMARY:'.addcslashes($h->name, ',;'), 'END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines), 200, ['Content-Type' => 'text/calendar', 'Content-Disposition' => 'attachment; filename="mbuniehub-hr.ics"']);
    }

    /** Permission-filtered search; confidential cases never appear here. */
    public function search(Request $request)
    {
        $q = trim((string) $request->input('q'));
        $user = $request->user();
        $results = [];
        if (mb_strlen($q) >= 2) {
            $t = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $results['People'] = Person::visibleTo($user)->where(fn ($w) => $w->where('first_name', 'like', $t)->orWhere('last_name', 'like', $t)->orWhere('staff_number', 'like', $t)->orWhere('email', 'like', $t))
                ->take(10)->get()->map(fn ($p) => ['label' => $p->fullName(), 'meta' => $p->staff_number.' · '.$p->workerTypeLabel(), 'url' => route('hr.people.show', $p)])->all();
            if ($user->hrCan('hr.documents')) {
                $results['Documents'] = Document::where('title', 'like', $t)->orWhere('code', 'like', $t)->take(8)->get()
                    ->map(fn ($d) => ['label' => $d->code.' · '.$d->title, 'meta' => 'v'.$d->version, 'url' => route('hr.documents.index', ['q' => $d->code])])->all();
            }
            if ($user->hrCan('hr.recruit')) {
                $results['Vacancies'] = Vacancy::where('title', 'like', $t)->orWhere('code', 'like', $t)->take(6)->get()
                    ->map(fn ($v) => ['label' => $v->code.' · '.$v->title, 'meta' => $v->status, 'url' => route('hr.recruitment.index', ['vacancy' => $v->id])])->all();
            }
            $results = array_filter($results);
        }

        return view('hr.search', compact('q', 'results'));
    }

    public function tasks(Request $request)
    {
        return view('hr.tasks', ['tasks' => app(Navigator::class)->tasks($request->user())]);
    }

    public function messages(Request $request)
    {
        $user = $request->user();
        $inbox = Message::with('sender')->where('to_user_id', $user->id)->latest('id')->paginate(15);
        Message::where('to_user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
        Cache::forget('hr.badges.'.$user->id);
        $sent = Message::with('recipient')->where('from_user_id', $user->id)->latest('id')->take(10)->get();
        $recipients = User::where('id', '!=', $user->id)->get()->filter->hasHrAccess()->pluck('name', 'id')->all();

        return view('hr.messages', compact('inbox', 'sent', 'recipients'));
    }

    public function sendMessage(Request $request, OperationsService $ops)
    {
        $data = $request->validate(['to_user_id' => ['required', 'integer', 'exists:users,id'], 'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000']]);
        $ops->message($data['to_user_id'], $data['subject'], $data['body']);

        return $this->done('Message sent (inside HR only; no email).');
    }

    public function help()
    {
        return view('hr.help');
    }

    public function locale(Request $request)
    {
        $locale = (string) $request->input('locale');
        $request->session()->put('ui_locale', in_array($locale, ['en', 'sw', 'zh'], true) ? $locale : 'en');

        return back();
    }

    public function profile(Request $request)
    {
        return view('hr.profile', ['user' => $request->user()]);
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $request->user()->update(['password' => Hash::make($data['password'])]);
        Audit::log('auth.password', $request->user(), 'Password changed');

        return $this->done('Password updated.');
    }

    /** Employee self-service home. */
    public function myHr(Request $request, LeaveService $leave)
    {
        $p = $request->user()->person;
        if (! $p) {
            return view('hr.me', ['p' => null]);
        }
        $today = Attendance::where('staff_id', $p->id)->whereDate('date', today())->first();
        $balances = \App\Hr\Models\LeaveType::where('is_active', true)->get()->filter(fn ($t) => $leave->eligible($p, $t))
            ->map(fn ($t) => ['type' => $t, 'bal' => $leave->balance($p, $t, (int) today()->year)]);
        $shift = ShiftAssignment::where('staff_id', $p->id)->whereDate('date', today())->first();
        $payslips = PayrollItem::with('period')->where('finance_staff_id', $p->id)->whereHas('period', fn ($q) => $q->whereIn('status', ['submitted', 'reviewed', 'pending_approval', 'approved', 'paid']))->latest('id')->take(6)->get();
        $requests = Approval::where('subject_staff_id', $p->id)->latest('id')->take(8)->get();
        $announcements = Announcement::where('status', 'published')->latest('publish_at')->take(4)->get();
        $onboarding = Onboarding::with('tasks')->where('staff_id', $p->id)->where('status', 'in_progress')->first();

        return view('hr.me', compact('p', 'today', 'balances', 'shift', 'payslips', 'requests', 'announcements', 'onboarding') + ['leave' => $leave]);
    }

    public function updateMyDetails(Request $request, PeopleService $people)
    {
        $p = $request->user()->person;
        abort_unless($p, 403, 'Your login is not linked to an HR record yet. Ask HR to link it.');

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'alternative_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
        ]);

        $people->updateSelf($p, $data);

        return back()->with('success', 'Your details were updated. Name, position, salary and bank changes still go through HR.');
    }

    public function clock(Request $request, TimeService $time)
    {
        $data = $request->validate(['action' => ['required', 'in:in,out']]);
        $row = $time->clock($this->me(), $data['action']);

        return $this->done('Checked '.$data['action'].' at '.now()->format('H:i').($row->status === 'late' ? ' (late).' : '.'));
    }
}
