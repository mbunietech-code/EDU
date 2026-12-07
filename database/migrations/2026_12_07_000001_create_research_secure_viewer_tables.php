<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Secure view-only reader for research drafts/final work:
 *  - annotations: the customer's "change this here" notes, pinned to a page position
 *  - view logs:   who opened / streamed which file, from where
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_file_annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('research_request_file_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->decimal('x_pct', 6, 3);
            $table->decimal('y_pct', 6, 3);
            $table->text('body');
            $table->timestamp('sent_at')->nullable();   // set when bundled into a revision request
            $table->timestamps();

            $table->index(['research_request_file_id', 'page'], 'rfa_file_page_idx');
        });

        Schema::create('research_file_view_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('research_request_file_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);               // open, stream, blocked, copy_attempt, print_attempt, screenshot_key
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['research_request_file_id', 'created_at'], 'rfvl_file_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_file_view_logs');
        Schema::dropIfExists('research_file_annotations');
    }
};
