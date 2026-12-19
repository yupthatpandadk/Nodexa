<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_quotes') && !Schema::hasColumn('nodexa_quotes', 'product_type')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                // The package the quote is for: 'game' (nodexa_store_products) or 'vps' (nodexa_flax_products). Optional.
                $table->string('product_type', 10)->nullable()->after('service_id');
                $table->unsignedBigInteger('product_id')->nullable()->after('product_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_quotes', 'product_type')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                $table->dropColumn(['product_type', 'product_id']);
            });
        }
    }
};
