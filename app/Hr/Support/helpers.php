<?php

if (! function_exists('hr_can')) {
    function hr_can(string $permission): bool
    {
        return (bool) auth()->user()?->hrCan($permission);
    }
}

if (! function_exists('hr_money')) {
    function hr_money(float|int|string|null $v): string
    {
        $v = (float) $v;

        return 'TZS '.number_format($v, abs($v - round($v)) >= 0.005 ? 2 : 0);
    }
}

if (! function_exists('hr_date')) {
    function hr_date($date, string $format = 'd M Y'): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format($format) : '—';
    }
}

if (! function_exists('hr_t')) {
    /** Tiny bilingual helper for navigation labels (navbar 10: Kiswahili / English). */
    function hr_t(string $en): string
    {
        if (app()->getLocale() !== 'sw') {
            return $en;
        }
        static $sw = null;
        $sw ??= [
            'Dashboard' => 'Dashibodi', 'HR Calendar' => 'Kalenda ya HR', 'People Management' => 'Usimamizi wa Watu', 'Organization Structure' => 'Muundo wa Taasisi',
            'Recruitment Management' => 'Ajira', 'Onboarding & Probation' => 'Kuanza Kazi & Majaribio', 'Contracts & Documents' => 'Mikataba & Nyaraka',
            'Attendance & Timesheets' => 'Mahudhurio', 'Shifts & Overtime' => 'Zamu & Muda wa Ziada', 'Leave & Holidays' => 'Likizo & Sikukuu',
            'Payroll & Compensation' => 'Mishahara', 'Benefits Management' => 'Mafao', 'Performance Management' => 'Utendaji', 'Training & Development' => 'Mafunzo',
            'People Relations & Discipline' => 'Mahusiano & Nidhamu', 'Requests & Approvals' => 'Maombi & Idhini', 'Asset Assignments' => 'Vifaa vya Kazi',
            'Offboarding Management' => 'Kuondoka Kazini', 'Announcements' => 'Matangazo', 'HR Reports & Analytics' => 'Ripoti za HR',
            'HR Policies & Compliance' => 'Sera & Uzingatiaji', 'HR Settings' => 'Mipangilio ya HR', 'Overview' => 'Muhtasari',
            'People & organization' => 'Watu & taasisi', 'Time, pay & benefits' => 'Muda, malipo & mafao', 'Performance & wellbeing' => 'Utendaji & ustawi',
            'HR operations' => 'Shughuli za HR', 'Administration' => 'Utawala', 'Quick add' => 'Ongeza haraka', 'Approvals' => 'Idhini', 'My tasks' => 'Kazi zangu',
            'Notifications' => 'Taarifa', 'Messages' => 'Ujumbe', 'Help' => 'Msaada', 'Profile' => 'Wasifu', 'Sign out' => 'Toka', 'Search people…' => 'Tafuta watu…',
            'My HR' => 'HR Yangu',
        ];

        return $sw[$en] ?? $en;
    }
}
