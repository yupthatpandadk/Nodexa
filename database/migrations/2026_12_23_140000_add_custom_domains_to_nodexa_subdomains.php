<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A customer's own domain (play.mydomain.dk) pointed at the server by the customer.
        Schema::table('nodexa_subdomains', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_subdomains', 'custom')) {
                $table->boolean('custom')->default(false);
                $table->timestamp('verified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nodexa_subdomains', function (Blueprint $table) {
            if (Schema::hasColumn('nodexa_subdomains', 'custom')) {
                $table->dropColumn(['custom', 'verified_at']);
            }
        });
    }
};
