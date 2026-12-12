<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The customer's own price proposal while the quoted price is not agreed yet (null = none waiting). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research_requests', function (Blueprint $table) {
            $table->decimal('counter_amount', 12, 2)->nullable();
            $table->string('counter_note', 1000)->nullable();
            $table->timestamp('counter_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('research_requests', function (Blueprint $table) {
            $table->dropColumn(['counter_amount', 'counter_note', 'counter_at']);
        });
    }
};
