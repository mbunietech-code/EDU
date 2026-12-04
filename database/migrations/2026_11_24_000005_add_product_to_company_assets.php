<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The product a company asset pays for. Live already gets this from database/alters/0050. */
return new class extends Migration
{
    public function up(): void
    {
        $this->addMissing('company_assets', [
            'product_id' => fn (Blueprint $table) => $table->unsignedBigInteger('product_id')->nullable()->after('responsible_id'),
        ]);
    }

    public function down(): void
    {
        // Left in place: on live these belong to database/alters/0050 and hold real data.
    }

    /** @param array<string, Closure> $columns */
    private function addMissing(string $table, array $columns): void
    {
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $add($blueprint));
            }
        }
    }
};
