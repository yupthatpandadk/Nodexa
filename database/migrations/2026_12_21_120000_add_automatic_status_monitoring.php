<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_status_components', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_status_components', 'check_type')) {
                // website, panel, nodes, sftp, database or manual
                $table->string('check_type', 20)->default('manual');
                $table->boolean('auto')->default(true);
                $table->unsignedSmallInteger('fail_count')->default(0);
                $table->unsignedInteger('response_ms')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamp('last_checked_at')->nullable();
            }
        });
        foreach (['website' => 'website', 'control-panel' => 'panel', 'game-nodes' => 'nodes', 'sftp' => 'sftp', 'database' => 'database'] as $slug => $type) {
            DB::table('nodexa_status_components')->where('slug', $slug)->where('check_type', 'manual')->update(['check_type' => $type]);
        }

        if (!Schema::hasTable('nodexa_status_daily')) {
            Schema::create('nodexa_status_daily', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('component_id');
                $table->date('day');
                $table->unsignedInteger('checks')->default(0);
                $table->unsignedInteger('ok_checks')->default(0);
                $table->unsignedInteger('degraded_checks')->default(0);
                $table->unsignedInteger('down_checks')->default(0);
                $table->unsignedBigInteger('response_ms_total')->default(0);
                $table->unique(['component_id', 'day']);
            });
        }
        if (!Schema::hasTable('nodexa_status_samples')) {
            // Recent response times for the charts; older rows are pruned.
            Schema::create('nodexa_status_samples', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('component_id')->index();
                $table->string('status', 20);
                $table->unsignedInteger('response_ms')->nullable();
                $table->timestamp('checked_at')->index();
            });
        }

        Schema::table('nodexa_incidents', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_incidents', 'component_id')) {
                $table->unsignedBigInteger('component_id')->nullable()->index();
                $table->boolean('auto')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_status_samples');
        Schema::dropIfExists('nodexa_status_daily');
        Schema::table('nodexa_incidents', function (Blueprint $table) {
            foreach (['component_id', 'auto'] as $c) {
                if (Schema::hasColumn('nodexa_incidents', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('nodexa_status_components', function (Blueprint $table) {
            foreach (['check_type', 'auto', 'fail_count', 'response_ms', 'last_error', 'last_checked_at'] as $c) {
                if (Schema::hasColumn('nodexa_status_components', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
