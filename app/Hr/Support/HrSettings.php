<?php

namespace App\Hr\Support;

use App\Hr\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** HR rules and master settings (hr_settings). Legal values are starting points to be confirmed. */
final class HrSettings
{
    public const DEFAULTS = [
        'work_start' => '08:00',
        'work_end' => '17:00',
        'late_after_minutes' => '15',
        'weekend_days' => '6,7',
        'leave_approver' => 'manager',      // manager | hr
        'overtime_multiplier' => '1.5',
        'monthly_hours' => '173.33',
        // Statutory starting values (confirm with TRA / NSSF / WCF and counsel before go-live).
        'paye_bands' => '[[270000,0],[520000,0.08],[760000,0.20],[1000000,0.25],[null,0.30]]',
        'nssf_employee_rate' => '0.10',
        'nssf_employer_rate' => '0.10',
        'sdl_rate' => '0.035',
        'wcf_rate' => '0.005',
        'small_group_threshold' => '3',
        'applicant_retention_months' => '12',
        'demo_data' => '0',
    ];

    public static function get(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    public static function float(string $key): float
    {
        return (float) self::get($key);
    }

    public static function all(): array
    {
        return Cache::remember('hr.settings', 300, fn () => Schema::hasTable('hr_settings')
            ? array_merge(self::DEFAULTS, Setting::pluck('value', 'key')->all()) : self::DEFAULTS);
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('hr.settings');
    }

    /** @return list<int> ISO weekday numbers (6 = Saturday, 7 = Sunday) */
    public static function weekendDays(): array
    {
        return array_map('intval', array_filter(explode(',', (string) self::get('weekend_days'))));
    }

    /** Monthly PAYE on taxable pay using the configured bands. */
    public static function paye(float $taxable): float
    {
        $bands = json_decode((string) self::get('paye_bands'), true) ?: [];
        $tax = 0.0;
        $lower = 0.0;
        foreach ($bands as [$upper, $rate]) {
            $top = $upper === null ? $taxable : min($taxable, (float) $upper);
            if ($top > $lower) {
                $tax += ($top - $lower) * (float) $rate;
            }
            if ($upper === null || $taxable <= (float) $upper) {
                break;
            }
            $lower = (float) $upper;
        }

        return round($tax, 2);
    }
}
