<?php

if (! function_exists('dm_can')) {
    function dm_can(string $permission): bool
    {
        return (bool) auth()->user()?->dmCan($permission);
    }
}

if (! function_exists('dm_money')) {
    function dm_money(float|int|string|null $v): string
    {
        $v = (float) $v;

        return 'TZS '.number_format($v, abs($v - round($v)) >= 0.005 ? 2 : 0);
    }
}

if (! function_exists('dm_num')) {
    function dm_num(float|int|string|null $v): string
    {
        $v = (float) $v;

        return $v >= 1_000_000 ? round($v / 1_000_000, 1).'M' : ($v >= 10_000 ? round($v / 1000, 1).'K' : number_format($v));
    }
}

if (! function_exists('dm_date')) {
    function dm_date($date, string $format = 'd M Y'): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format($format) : '—';
    }
}

if (! function_exists('dm_platform')) {
    function dm_platform(?string $key): string
    {
        return config('digital.platforms.'.$key, (string) $key);
    }
}

if (! function_exists('dm_t')) {
    /** Bilingual helper for navigation labels (Kiswahili / English). */
    function dm_t(string $en): string
    {
        if (app()->getLocale() !== 'sw') {
            return $en;
        }
        static $sw = null;
        $sw ??= [
            'Dashboard' => 'Dashibodi', 'Social Media Accounts' => 'Akaunti za Mitandao', 'Content Calendar' => 'Kalenda ya Maudhui', 'Content Studio' => 'Studio ya Maudhui',
            'Post Management' => 'Machapisho', 'Campaign Management' => 'Kampeni', 'Ads Budgets & Spend' => 'Bajeti & Matumizi', 'Audience & Community' => 'Hadhira & Jamii',
            'Leads & Inquiries' => 'Wateja Watarajiwa', 'Analytics & Insights' => 'Takwimu', 'Team & Task Management' => 'Timu & Kazi', 'Approvals & Workflow' => 'Idhini',
            'Reports & Exports' => 'Ripoti', 'Brand & Digital Assets' => 'Chapa & Mafaili', 'Notifications & Activity' => 'Taarifa & Shughuli', 'Settings & Integrations' => 'Mipangilio',
            'Overview' => 'Muhtasari', 'Content' => 'Maudhui', 'Growth' => 'Ukuaji', 'Operations' => 'Uendeshaji', 'Search…' => 'Tafuta…', 'New' => 'Mpya',
            'Approvals' => 'Idhini', 'My tasks' => 'Kazi zangu', 'Notifications' => 'Taarifa', 'Inbox' => 'Ujumbe', 'Help' => 'Msaada', 'Profile' => 'Wasifu', 'Sign out' => 'Toka',
        ];

        return $sw[$en] ?? $en;
    }
}
