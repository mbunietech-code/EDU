<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Front-page social proof:
 *  - testimonials: a customer writes (and adds a photo); an admin approves it before it shows on the home page
 *  - spotlights:   admin-chosen "Best of the month / year" people with a short motivation line
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->unsignedTinyInteger('rating')->default(5);
            $table->string('role_label', 120)->nullable();      // e.g. "MSc student, UDSM"
            $table->string('photo_path')->nullable();           // private disk
            $table->string('status', 20)->default('pending');   // pending, approved, rejected
            $table->boolean('is_featured')->default(false);
            $table->string('admin_note', 500)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique('user_id');                          // one testimonial per customer (editing resets it to pending)
            $table->index(['status', 'is_featured']);
        });

        Schema::create('spotlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name', 120);
            $table->string('kind', 10);                         // month, year
            $table->date('period');                             // first day of the month / of the year
            $table->string('title', 120);                       // "Best Researcher", "Best Customer"
            $table->string('motivation', 400)->nullable();
            $table->string('photo_path')->nullable();           // private disk
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['kind', 'period', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spotlights');
        Schema::dropIfExists('testimonials');
    }
};
