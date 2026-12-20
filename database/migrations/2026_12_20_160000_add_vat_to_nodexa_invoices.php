<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_invoices') && !Schema::hasColumn('nodexa_invoices', 'vat_amount')) {
            Schema::table('nodexa_invoices', function (Blueprint $table) {
                // VAT contained in the total, frozen when the invoice is paid.
                $table->decimal('vat_rate', 5, 2)->nullable()->after('tax');
                $table->decimal('vat_amount', 12, 2)->nullable()->after('vat_rate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_invoices', 'vat_amount')) {
            Schema::table('nodexa_invoices', fn (Blueprint $table) => $table->dropColumn(['vat_rate', 'vat_amount']));
        }
    }
};
