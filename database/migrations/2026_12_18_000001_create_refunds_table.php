<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('refunds')) {
            return;
        }
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('subscription_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('amount_paid', 14, 2);
            $table->unsignedInteger('total_days');
            $table->unsignedInteger('used_days');
            $table->decimal('amount', 14, 2);
            $table->date('requested_on');
            $table->string('method', 40);
            $table->string('reference', 100);
            $table->string('reason', 500);
            $table->unsignedBigInteger('refunded_by');
            $table->timestamps();
            $table->index('subscription_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
