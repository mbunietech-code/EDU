<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin calendar. Live already gets this table from database/alters/0052. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calendar_events')) {
            return;
        }

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('notes')->nullable();
            $table->date('event_date')->index();
            $table->time('event_time')->nullable();
            $table->string('visibility', 10)->default('private');
            $table->boolean('remind')->default(false);
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
