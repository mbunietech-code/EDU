<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hub outbox (events we send to MChat / VPN) and inbox (events we received).
 * Mirrors database/alters/0032_2026_10_10_hub_tables.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hub_outbox')) {
            Schema::create('hub_outbox', function (Blueprint $table) {
                $table->id();
                $table->uuid('event_id');
                $table->string('target', 20);
                $table->string('type', 100);
                $table->json('payload');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
                $table->unique(['event_id', 'target']);
                $table->index(['delivered_at', 'next_attempt_at']);
            });
        }

        if (! Schema::hasTable('hub_inbox')) {
            Schema::create('hub_inbox', function (Blueprint $table) {
                $table->id();
                $table->uuid('event_id')->unique();
                $table->string('source', 20);
                $table->string('type', 100);
                $table->json('payload');
                $table->string('status', 20)->default('received');
                $table->text('error')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
                $table->index(['type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_inbox');
        Schema::dropIfExists('hub_outbox');
    }
};
