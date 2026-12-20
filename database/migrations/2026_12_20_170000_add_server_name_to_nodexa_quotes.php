<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_quotes') && !Schema::hasColumn('nodexa_quotes', 'server_name')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                // For quotes on a new game server: the name the customer chose and the store order it became.
                $table->string('server_name', 80)->nullable()->after('subject');
                $table->unsignedBigInteger('order_id')->nullable()->after('invoice_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_quotes', 'server_name')) {
            Schema::table('nodexa_quotes', fn (Blueprint $table) => $table->dropColumn(['server_name', 'order_id']));
        }
    }
};
