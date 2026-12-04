<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The HR columns on finance_staff (the team page reads user_id). Live already gets them from database/alters/0047. */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'worker_type' => fn (Blueprint $t) => $t->string('worker_type', 20)->default('employee'),
            'user_id' => fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable(),
            'manager_staff_id' => fn (Blueprint $t) => $t->unsignedBigInteger('manager_staff_id')->nullable(),
            'hr_team_id' => fn (Blueprint $t) => $t->unsignedBigInteger('hr_team_id')->nullable(),
            'pay_group_id' => fn (Blueprint $t) => $t->unsignedBigInteger('pay_group_id')->nullable(),
            'work_location' => fn (Blueprint $t) => $t->string('work_location', 120)->nullable(),
            'engagement_end_date' => fn (Blueprint $t) => $t->date('engagement_end_date')->nullable(),
            'allowances' => fn (Blueprint $t) => $t->decimal('allowances', 14, 2)->default(0),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('finance_staff', $name)) {
                Schema::table('finance_staff', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        // Left in place: on live these columns belong to database/alters/0047 and hold HR data.
    }
};
