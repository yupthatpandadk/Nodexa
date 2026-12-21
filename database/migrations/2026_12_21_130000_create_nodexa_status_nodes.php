<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        // Live state of every node for the status page.
        if (!Schema::hasTable('nodexa_status_nodes')) {
            Schema::create('nodexa_status_nodes', function (Blueprint $table) {
                $table->unsignedInteger('node_id')->primary();
                $table->string('engine_status', 20)->default('operational');
                $table->string('sftp_status', 20)->default('operational');
                $table->unsignedSmallInteger('fail_count')->default(0);
                $table->unsignedInteger('response_ms')->nullable();
                $table->timestamp('last_checked_at')->nullable();
            });
        }
        if (!Schema::hasTable('nodexa_status_node_daily')) {
            Schema::create('nodexa_status_node_daily', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('node_id');
                $table->date('day');
                $table->unsignedInteger('checks')->default(0);
                $table->unsignedInteger('down_checks')->default(0);
                $table->unique(['node_id', 'day']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_status_node_daily');
        Schema::dropIfExists('nodexa_status_nodes');
    }
};
