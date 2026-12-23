<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mirrors database/alters/0034_2026_12_19_mbunie_plan_code.sql. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plans', 'mbunie_plan_code')) {
            Schema::table('plans', function (Blueprint $table) {
                $table->string('mbunie_plan_code', 40)->nullable()->after('mvpn_plan_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plans', 'mbunie_plan_code')) {
            Schema::table('plans', function (Blueprint $table) {
                $table->dropColumn('mbunie_plan_code');
            });
        }
    }
};
