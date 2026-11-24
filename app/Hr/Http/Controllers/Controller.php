<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Department;
use App\Hr\Models\Person;
use App\Hr\Support\HrException;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    protected function done(string $message, ?string $to = null)
    {
        return ($to ? redirect($to) : back())->with('success', $message);
    }

    /** The signed-in user's own person record (self-service). */
    protected function me(): Person
    {
        return auth()->user()->person ?? throw new HrException('Your account is not linked to a person record yet. Ask HR to link it in People Management.');
    }

    /** People the current user may act on, as select options. */
    protected function peopleOptions(bool $activeOnly = true): array
    {
        return Person::visibleTo(auth()->user())->when($activeOnly, fn ($q) => $q->active())->orderBy('first_name')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->fullName().' ('.$p->staff_number.')'])->all();
    }

    protected function departments(): array
    {
        return Department::orderBy('name')->pluck('name', 'id')->all();
    }

    /** Server-side scope check for actions about a specific person. */
    protected function assertCanActOn(int $staffId, string $hrPermission): void
    {
        $u = auth()->user();
        if ($u->hrCan($hrPermission) || (int) $u->person?->id === $staffId || in_array($staffId, $u->teamStaffIds(), true)) {
            return;
        }
        abort(403, 'This person is outside your scope.');
    }

    protected function csv(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $r), ',', '"', '\\');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
