<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nodexa_quotes') && !Schema::hasColumn('nodexa_quotes', 'service_type')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                // The customer's server the quote is for: 'server' (game server) or 'vps'. Optional.
                $table->string('service_type', 10)->nullable()->after('user_id');
                $table->unsignedBigInteger('service_id')->nullable()->after('service_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nodexa_quotes', 'service_type')) {
            Schema::table('nodexa_quotes', function (Blueprint $table) {
                $table->dropColumn(['service_type', 'service_id']);
            });
        }
    }
};
