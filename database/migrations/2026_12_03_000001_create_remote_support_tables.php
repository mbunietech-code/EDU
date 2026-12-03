<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remote support: an admin asks to control a customer's computer, the customer
 * allows it on a one-time page, and every step is recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_support_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('code', 12)->unique();
            $table->string('status', 20)->default('pending');   // pending, allowed, ended, expired
            $table->string('provider', 20)->default('meshcentral');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->string('consent_ip', 45)->nullable();
            $table->text('consent_user_agent')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['conversation_id', 'status']);
        });

        Schema::create('remote_support_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remote_support_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40);                        // requested, allowed, ended, expired
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['remote_support_session_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_support_events');
        Schema::dropIfExists('remote_support_sessions');
    }
};
