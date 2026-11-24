<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Department;
use App\Finance\Models\GlAccount;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\TaxCode;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    protected function done(string $message, ?string $to = null)
    {
        return ($to ? redirect($to) : back())->with('success', $message);
    }

    /** @return array<int,string> */
    protected function moneyOptions(): array
    {
        return MoneyAccount::active()->whereNotNull('gl_account_id')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name.' ('.$a->typeLabel().')'])->all();
    }

    /** @return array<int,string> */
    protected function departmentOptions(): array
    {
        return Department::active()->pluck('name', 'id')->all();
    }

    /** @return array<int,string> */
    protected function accountOptions(array $types): array
    {
        return GlAccount::postable()->whereIn('type', $types)->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all();
    }

    protected function taxCodes()
    {
        return TaxCode::where('is_active', true)->orderBy('kind')->orderBy('code')->get();
    }

    /** @return array{0:string,1:string} from, to (defaults to this month) */
    protected function period(Request $request, string $default = 'month'): array
    {
        $from = $request->date('from')?->toDateString();
        $to = $request->date('to')?->toDateString();
        if (! $from || ! $to) {
            [$from, $to] = match ($default) {
                'year' => [today()->startOfYear()->toDateString(), today()->toDateString()],
                'quarter' => [today()->firstOfQuarter()->toDateString(), today()->toDateString()],
                default => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            };
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    protected function csv(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                // Neutralise spreadsheet formula injection.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $r), ',', '"', '\\');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
