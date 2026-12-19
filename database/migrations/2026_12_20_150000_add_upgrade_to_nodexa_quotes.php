<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_quotes') && !Schema::hasColumn('nodexa_quotes', 'upgrade_memory')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                // Extra resources for the linked game server, applied when the invoice is paid.
                $table->unsignedInteger('upgrade_memory')->default(0)->after('product_id'); // MiB
                $table->unsignedInteger('upgrade_cpu')->default(0)->after('upgrade_memory'); // %
                $table->unsignedInteger('upgrade_disk')->default(0)->after('upgrade_cpu'); // MiB
                // Set once the paid quote has been applied to the server and subscription.
                $table->timestamp('applied_at')->nullable()->after('accepted_at');
                $table->string('apply_error', 500)->nullable()->after('applied_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_quotes', 'upgrade_memory')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                $table->dropColumn(['upgrade_memory', 'upgrade_cpu', 'upgrade_disk', 'applied_at', 'apply_error']);
            });
        }
    }
};
