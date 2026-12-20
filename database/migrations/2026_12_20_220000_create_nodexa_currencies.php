<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_currencies')) {
            Schema::create('nodexa_currencies', function (Blueprint $table) {
                $table->string('code', 3)->primary();
                $table->string('name', 60);
                $table->string('symbol', 8);
                $table->boolean('symbol_after')->default(true);
                // Units of this currency for 1 DKK.
                $table->decimal('rate', 16, 8);
                $table->boolean('enabled')->default(true);
                $table->boolean('auto_update')->default(true);
                $table->timestamp('rate_updated_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_currencies');
    }
};
