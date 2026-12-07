<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customers tell us about a problem, an idea or praise; the team reads, answers and closes each one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                          // problem, suggestion, praise, other
            $table->string('page_url', 255)->nullable();         // where the customer was
            $table->text('message');
            $table->string('screenshot_path')->nullable();       // private disk, WebP
            $table->string('user_agent', 255)->nullable();
            $table->string('status', 20)->default('new');        // new, seen, resolved
            $table->text('admin_reply')->nullable();             // shown back to the customer
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_reports');
    }
};
