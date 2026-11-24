<?php

namespace App\Finance\Support;

use App\Finance\Models\Sequence;
use Illuminate\Support\Facades\DB;

/** Gap-free document numbers per prefix and year: INV-2026-0001. */
final class Numbering
{
    public static function next(string $prefix, ?int $year = null): string
    {
        $year ??= (int) now()->year;

        return DB::transaction(function () use ($prefix, $year) {
            $seq = Sequence::where('prefix', $prefix)->where('year', $year)->lockForUpdate()->first();
            if (! $seq) {
                $seq = Sequence::create(['prefix' => $prefix, 'year' => $year, 'last_number' => 0]);
            }
            $seq->increment('last_number');

            return sprintf('%s-%d-%04d', $prefix, $year, $seq->last_number);
        });
    }
}
