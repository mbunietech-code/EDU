<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\Campaign;
use App\Digital\Models\Channel;
use App\Digital\Services\Navigator;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    protected function done(string $message, ?string $to = null)
    {
        Navigator::forget();

        return ($to ? redirect($to) : back())->with('success', $message);
    }

    protected function channelOptions(): array
    {
        return Channel::orderBy('platform')->get()->mapWithKeys(fn ($c) => [$c->id => dm_platform($c->platform).' · '.$c->name])->all();
    }

    protected function campaignOptions(bool $openOnly = true): array
    {
        return Campaign::when($openOnly, fn ($q) => $q->where('status', '!=', 'closed'))->orderByDesc('id')->pluck('name', 'id')->all();
    }

    /** Users with Digital access (assignees). */
    protected function teamOptions(): array
    {
        return User::orderBy('name')->get()->filter->hasDigitalAccess()->pluck('name', 'id')->all();
    }

    /** CSV with a BOM and formula-injection guard. */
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

    /** Date range from the request (default: last 30 days), Africa/Dar_es_Salaam. */
    protected function range(\Illuminate\Http\Request $r, int $days = 30): array
    {
        $to = $r->date('to')?->toDateString() ?? today()->toDateString();
        $from = $r->date('from')?->toDateString() ?? today()->subDays($days - 1)->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to, 'channel' => $r->integer('channel') ?: null, 'campaign' => $r->integer('campaign') ?: null];
    }
}
