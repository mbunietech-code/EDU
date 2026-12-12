<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the sender last changed a chat message on a research request (null = never edited). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research_request_messages', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('research_request_messages', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
