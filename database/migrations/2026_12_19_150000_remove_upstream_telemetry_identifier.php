<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nodexa does not send telemetry. Remove the anonymous installation ID that
 * the upstream Pterodactyl telemetry collector stored, if it exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'like', '%telemetry%')->delete();
        }
    }

    public function down(): void
    {
        // Nothing to restore: the identifier was random and is no longer used.
    }
};
