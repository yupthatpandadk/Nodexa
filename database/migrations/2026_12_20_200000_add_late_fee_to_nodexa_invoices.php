<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_invoices', 'late_fee')) {
                $table->decimal('late_fee', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('nodexa_invoices', 'suspended_at')) {
                $table->timestamp('suspended_at')->nullable();
            }
            if (!Schema::hasColumn('nodexa_invoices', 'termination_warned_at')) {
                $table->timestamp('termination_warned_at')->nullable();
            }
        });

        // Overdue invoices were suspended right away before this release.
        DB::table('nodexa_invoices')->where('status', 'overdue')->whereNull('suspended_at')
            ->update(['suspended_at' => DB::raw('COALESCE(overdue_notified_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            foreach (['late_fee', 'suspended_at', 'termination_warned_at'] as $column) {
                if (Schema::hasColumn('nodexa_invoices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
