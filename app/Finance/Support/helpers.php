<?php

use App\Finance\Support\Money;

if (! function_exists('fin_money')) {
    function fin_money(float|int|string|null $v, ?string $currency = null): string
    {
        return Money::format($v, $currency);
    }
}

if (! function_exists('fin_amount')) {
    function fin_amount(float|int|string|null $v): string
    {
        return Money::format($v, null, false);
    }
}

if (! function_exists('fin_short')) {
    function fin_short(float|int|string|null $v): string
    {
        return Money::short($v);
    }
}

if (! function_exists('fin_can')) {
    function fin_can(string $permission): bool
    {
        return (bool) auth()->user()?->financeCan($permission);
    }
}

if (! function_exists('fin_date')) {
    function fin_date($date, string $format = 'd M Y'): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format($format) : '—';
    }
}
