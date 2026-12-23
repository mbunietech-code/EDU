<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mirrors database/alters/0033_2026_10_10_hub_sso_codes.sql. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hub_sso_codes')) {
            return;
        }

        Schema::create('hub_sso_codes', function (Blueprint $table) {
            $table->id();
            $table->char('code_hash', 64)->unique();
            $table->string('client', 20);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('redirect_uri');
            $table->string('code_challenge', 128);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_sso_codes');
    }
};
