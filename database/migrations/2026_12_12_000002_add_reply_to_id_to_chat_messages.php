<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Reply" in chat: the message being answered, on research request and live class chats. */
return new class extends Migration
{
    private const TABLES = ['research_request_messages', 'learning_room_messages'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('reply_to_id')->nullable()->after('user_id');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('reply_to_id');
            });
        }
    }
};
