<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_invoices') && !Schema::hasColumn('nodexa_invoices', 'transfer_reported_at')) {
            Schema::table('nodexa_invoices', function (Blueprint $table) {
                // Set when the customer says they paid by bank transfer; an admin confirms it.
                $table->timestamp('transfer_reported_at')->nullable()->after('paid_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_invoices', 'transfer_reported_at')) {
            Schema::table('nodexa_invoices', fn (Blueprint $table) => $table->dropColumn('transfer_reported_at'));
        }
    }
};
