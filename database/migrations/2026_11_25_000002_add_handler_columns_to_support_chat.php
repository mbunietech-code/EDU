<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Support chat: who wrote a staff message and who is serving. Live already gets these from database/alters/0051. */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            ['chat_messages', 'sender_id', fn (Blueprint $t) => $t->unsignedBigInteger('sender_id')->nullable()],
            ['conversations', 'handled_by', fn (Blueprint $t) => $t->unsignedBigInteger('handled_by')->nullable()],
            ['conversations', 'handled_at', fn (Blueprint $t) => $t->timestamp('handled_at')->nullable()],
        ];

        foreach ($columns as [$table, $column, $add]) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $add($blueprint));
            }
        }
    }

    public function down(): void
    {
        // Left in place: on live these columns belong to database/alters/0051 and hold chat history.
    }
};
