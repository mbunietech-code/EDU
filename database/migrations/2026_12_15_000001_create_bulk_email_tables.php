<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bulk_emails')) {
            Schema::create('bulk_emails', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('subject', 150);
                $table->text('body');
                $table->string('audience', 500)->nullable();
                $table->json('filters')->nullable();
                $table->string('status', 20)->default('sending');
                $table->string('paused_reason', 250)->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
                $table->index('status');
            });
        }

        if (! Schema::hasTable('bulk_email_recipients')) {
            Schema::create('bulk_email_recipients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bulk_email_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('email', 190);
                $table->string('name', 150)->nullable();
                $table->string('status', 20)->default('pending');
                $table->string('error', 250)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->index(['bulk_email_id', 'status']);
            });
        }

        if (! Schema::hasTable('bulk_email_optouts')) {
            Schema::create('bulk_email_optouts', function (Blueprint $table) {
                $table->id();
                $table->string('email', 190)->unique();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_email_optouts');
        Schema::dropIfExists('bulk_email_recipients');
        Schema::dropIfExists('bulk_emails');
    }
};
