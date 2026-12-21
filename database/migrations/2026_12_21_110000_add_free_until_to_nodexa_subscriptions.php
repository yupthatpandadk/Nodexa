<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_subscriptions', 'free_until')) {
                // End of a limited free period; billing starts again on this date. Null = free for good.
                $table->timestamp('free_until')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nodexa_subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('nodexa_subscriptions', 'free_until')) {
                $table->dropColumn('free_until');
            }
        });
    }
};
