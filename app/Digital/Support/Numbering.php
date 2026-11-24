<?php

namespace App\Digital\Support;

use App\Digital\Models\Sequence;
use Illuminate\Support\Facades\DB;

/** Gap-free reference numbers per prefix and year: POST-2026-0001. */
final class Numbering
{
    public static function next(string $prefix, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($prefix, $year) {
            $seq = Sequence::where('prefix', $prefix)->where('year', $year)->lockForUpdate()->first()
                ?? Sequence::create(['prefix' => $prefix, 'year' => $year, 'last_number' => 0]);
            $seq->increment('last_number');

            return sprintf('%s-%d-%04d', $prefix, $year, $seq->last_number);
        });
    }
}
