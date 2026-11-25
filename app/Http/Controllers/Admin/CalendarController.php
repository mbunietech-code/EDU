<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CalendarEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The admin calendar: dated events and reminders, private to the creator or shared with all admins. */
class CalendarController extends Controller
{
    public function index(Request $request): View
    {
        $month = $this->month((string) $request->query('month', ''));
        $events = CalendarEvent::query()->visibleTo($request->user())->with('creator:id,name')
            ->whereBetween('event_date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderBy('event_date')->orderBy('event_time')->get();

        $upcoming = CalendarEvent::query()->visibleTo($request->user())->with('creator:id,name')
            ->whereDate('event_date', '>=', today())->whereDate('event_date', '<=', today()->addDays(30))
            ->orderBy('event_date')->orderBy('event_time')->limit(12)->get();

        return view('admin.calendar.index', [
            'month' => $month,
            'events' => $events,
            'byDay' => $events->groupBy(fn (CalendarEvent $e) => $e->event_date->toDateString()),
            'upcoming' => $upcoming,
            'prefillDate' => $this->safeDate((string) $request->query('date', '')) ?? today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = CalendarEvent::create($this->validated($request) + ['created_by' => $request->user()->id]);
        ActivityLog::log('calendar_event_created', 'CalendarEvent', $event->id, ['title' => $event->title, 'visibility' => $event->visibility]);

        return redirect()->route('admin.calendar.index', ['month' => $event->event_date->format('Y-m')])->with('success', 'Event added to the calendar.');
    }

    public function update(Request $request, CalendarEvent $event): RedirectResponse
    {
        abort_unless($event->editableBy($request->user()), 403);

        $data = $this->validated($request);
        // A new date or time starts the reminder over.
        if ($data['event_date'] !== $event->event_date->toDateString() || ($data['event_time'] ?? null) !== $event->timeLabel()) {
            $data['reminded_at'] = null;
        }
        $event->update($data);
        ActivityLog::log('calendar_event_updated', 'CalendarEvent', $event->id, ['title' => $event->title]);

        return redirect()->route('admin.calendar.index', ['month' => $event->event_date->format('Y-m')])->with('success', 'Event updated.');
    }

    public function destroy(Request $request, CalendarEvent $event): RedirectResponse
    {
        abort_unless($event->editableBy($request->user()), 403);

        $month = $event->event_date->format('Y-m');
        ActivityLog::log('calendar_event_deleted', 'CalendarEvent', $event->id, ['title' => $event->title]);
        $event->delete();

        return redirect()->route('admin.calendar.index', ['month' => $month])->with('success', 'Event removed.');
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'event_date' => ['required', 'date'],
            'event_time' => ['nullable', 'date_format:H:i'],
            'visibility' => ['required', Rule::in(array_keys(CalendarEvent::VISIBILITY))],
        ]);
        $data['event_date'] = Carbon::parse($data['event_date'])->toDateString();
        $data['remind'] = $request->boolean('remind');

        return $data;
    }

    private function month(string $value): Carbon
    {
        return preg_match('~^\d{4}-(0[1-9]|1[0-2])$~', $value) ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay() : today()->startOfMonth();
    }

    private function safeDate(string $value): ?string
    {
        return preg_match('~^\d{4}-\d{2}-\d{2}$~', $value) && strtotime($value) !== false ? $value : null;
    }
}
