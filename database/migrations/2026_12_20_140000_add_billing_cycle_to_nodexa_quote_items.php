<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_quote_items') && !Schema::hasColumn('nodexa_quote_items', 'billing_cycle')) {
            Schema::table('nodexa_quote_items', function (Blueprint $table) {
                // one_time, monthly, quarterly, semiannually, annually, biennially
                $table->string('billing_cycle', 20)->default('one_time')->after('total');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_quote_items', 'billing_cycle')) {
            Schema::table('nodexa_quote_items', fn (Blueprint $table) => $table->dropColumn('billing_cycle'));
        }
    }
};
