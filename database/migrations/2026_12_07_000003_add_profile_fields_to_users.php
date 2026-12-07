<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A fuller customer profile: photo (stored as WebP on the private disk) and a few lines about the person. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('institution', 160)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('bio', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_path', 'phone', 'institution', 'country', 'bio']);
        });
    }
};
