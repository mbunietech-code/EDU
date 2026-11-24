<?php

namespace Database\Seeders;

use App\Finance\Services\SetupService;
use Illuminate\Database\Seeder;

/** Chart of accounts, tax codes, fiscal periods, currencies and approval rules. No users. Safe to run again. */
class FinanceMasterSeeder extends Seeder
{
    public function run(): void
    {
        app(SetupService::class)->run();
    }
}
