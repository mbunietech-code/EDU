<?php

namespace App\Finance\Support;

final class Money
{
    public const EPSILON = 0.005;

    public static function round(float|int|string|null $v): float
    {
        return round((float) $v, 2);
    }

    public static function equals(float $a, float $b): bool
    {
        return abs($a - $b) < self::EPSILON;
    }

    public static function format(float|int|string|null $v, ?string $currency = null, bool $withCurrency = true): string
    {
        $v = (float) $v;
        $decimals = abs($v - round($v)) >= self::EPSILON ? 2 : 0;
        $s = number_format(abs($v), $decimals);
        $s = ($v < -self::EPSILON ? '-' : '').$s;

        return $withCurrency ? ($currency ?? config('finance.base_currency', 'TZS')).' '.$s : $s;
    }

    /** Short form for KPI cards: 1.2M, 350K. */
    public static function short(float|int|string|null $v): string
    {
        $v = (float) $v;
        $a = abs($v);
        $sign = $v < 0 ? '-' : '';
        if ($a >= 1_000_000_000) {
            return $sign.rtrim(rtrim(number_format($a / 1_000_000_000, 2), '0'), '.').'B';
        }
        if ($a >= 1_000_000) {
            return $sign.rtrim(rtrim(number_format($a / 1_000_000, 2), '0'), '.').'M';
        }
        if ($a >= 10_000) {
            return $sign.rtrim(rtrim(number_format($a / 1_000, 1), '0'), '.').'K';
        }

        return $sign.number_format($a);
    }
}
