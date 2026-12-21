<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_subscriptions', 'free')) {
                // A free subscription keeps the service running but is never invoiced.
                $table->boolean('free')->default(false);
                // The normal price, kept so billing can be started again.
                $table->decimal('regular_amount', 12, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nodexa_subscriptions', function (Blueprint $table) {
            foreach (['free', 'regular_amount'] as $column) {
                if (Schema::hasColumn('nodexa_subscriptions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
