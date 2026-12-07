<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Staff documents edited in the browser (WordCraft): the document, every saved version, and who it is shared with. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('research_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 180);
            $table->unsignedInteger('current_version')->default(0);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('last_saved_at')->nullable();
            $table->foreignId('last_saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_id', 'updated_at'], 'documents_owner_idx');
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('kind', 12);                      // create, upload, autosave, manual, restore
            $table->string('path');                           // private disk, never shown to the browser
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['document_id', 'version'], 'docver_unique');
        });

        Schema::create('document_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 8)->default('view');       // view, edit
            $table->timestamps();
            $table->unique(['document_id', 'user_id'], 'docshare_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_shares');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
