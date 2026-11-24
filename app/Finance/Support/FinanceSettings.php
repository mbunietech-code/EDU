<?php

namespace App\Finance\Support;

use App\Finance\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Key/value settings stored in finance_settings. */
final class FinanceSettings
{
    public const DEFAULTS = [
        'company_name' => 'MbunieHub',
        'company_tin' => '',
        'company_vrn' => '',
        'company_address' => 'Dar es Salaam, Tanzania',
        'accounting_basis' => 'accrual',
        'fiscal_year_start_month' => '1',
        'base_currency' => 'TZS',
        'invoice_terms' => 'Payment due within the agreed terms. Thank you for choosing MbunieHub.',
        'escalation_days' => '3',
        'demo_data' => '0',
        'auto_approve_below' => '0',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::all();

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    /** @return array<string,string|null> */
    public static function all(): array
    {
        return Cache::remember('finance.settings', 300, function () {
            if (! Schema::hasTable('finance_settings')) {
                return self::DEFAULTS;
            }

            return array_merge(self::DEFAULTS, Setting::pluck('value', 'key')->all());
        });
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('finance.settings');
    }

    public static function fiscalStartMonth(): int
    {
        return max(1, min(12, self::int('fiscal_year_start_month') ?: 1));
    }

    /** Fiscal year a date belongs to (named after the calendar year it starts in). */
    public static function fiscalYearOf(\DateTimeInterface|string $date): int
    {
        $d = \Illuminate\Support\Carbon::parse($date);

        return $d->month >= self::fiscalStartMonth() ? $d->year : $d->year - 1;
    }

    /** @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon} */
    public static function fiscalYearRange(int $year): array
    {
        $start = \Illuminate\Support\Carbon::create($year, self::fiscalStartMonth(), 1)->startOfDay();

        return [$start, $start->copy()->addYear()->subDay()->endOfDay()];
    }

    /** Fiscal month number 1..12 for a date. */
    public static function fiscalMonthOf(\DateTimeInterface|string $date): int
    {
        $d = \Illuminate\Support\Carbon::parse($date);

        return (($d->month - self::fiscalStartMonth() + 12) % 12) + 1;
    }
}
