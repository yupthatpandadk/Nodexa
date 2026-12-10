<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_addons') || Schema::hasColumn('nodexa_addons', 'install_limit')) {
            return;
        }

        Schema::table('nodexa_addons', function (Blueprint $table) {
            // Plugin/Mod Manager: installs allowed per server per period. 0 = unlimited, null = default.
            $table->unsignedInteger('install_limit')->nullable();
            $table->unsignedSmallInteger('install_period_minutes')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('nodexa_addons') && Schema::hasColumn('nodexa_addons', 'install_limit')) {
            Schema::table('nodexa_addons', function (Blueprint $table) {
                $table->dropColumn(['install_limit', 'install_period_minutes']);
            });
        }
    }
};
