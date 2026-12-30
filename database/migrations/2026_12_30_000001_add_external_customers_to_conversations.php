<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support chats that start inside the Mbunie VPN app. A VPN customer without
 * an EduHub account has no user_id; the external_* columns say who they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('external_source', 20)->nullable();
            $table->string('external_id', 64)->nullable();
            $table->string('external_name')->nullable();
            $table->string('external_contact')->nullable();
            $table->string('external_info')->nullable();
            $table->timestamp('external_seen_at')->nullable();
            $table->unique(['external_source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['external_source', 'external_id']);
            $table->dropColumn(['external_source', 'external_id', 'external_name', 'external_contact', 'external_info', 'external_seen_at']);
        });
    }
};
