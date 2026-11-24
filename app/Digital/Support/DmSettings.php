<?php

namespace App\Digital\Support;

use App\Digital\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Workspace rules (dm_settings). */
final class DmSettings
{
    public const DEFAULTS = [
        'allow_self_approval' => '1',          // one DMO today: self-approval allowed and logged (p.02)
        'schedule_gap_minutes' => '30',        // two posts on the same channel closer than this = conflict
        'publish_grace_minutes' => '30',       // a scheduled post not marked published after this = failed + alert
        'lead_retention_months' => '24',
        'community_sla_hours' => '24',
        'currency' => 'TZS',
        'demo_data' => '0',
    ];

    public static function get(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function all(): array
    {
        return Cache::remember('dm.settings', 300, fn () => Schema::hasTable('dm_settings')
            ? array_merge(self::DEFAULTS, Setting::pluck('value', 'key')->all()) : self::DEFAULTS);
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('dm.settings');
    }
}
