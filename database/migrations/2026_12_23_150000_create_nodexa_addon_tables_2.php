<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Script Store: your own FiveM scripts, who may install them, and where they are installed.
        if (!Schema::hasTable('nodexa_scripts')) {
            Schema::create('nodexa_scripts', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->string('version', 40)->default('1.0.0');
                $table->string('file', 255)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->boolean('free')->default(false);
                $table->string('buy_url', 255)->nullable();
                $table->boolean('enabled')->default(true);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('nodexa_script_grants')) {
            Schema::create('nodexa_script_grants', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('script_id');
                $table->unsignedInteger('user_id');
                $table->string('note', 190)->nullable();
                $table->timestamps();
                $table->unique(['script_id', 'user_id']);
            });
        }
        if (!Schema::hasTable('nodexa_script_installs')) {
            Schema::create('nodexa_script_installs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('script_id');
                $table->unsignedInteger('server_id');
                $table->string('version', 40);
                $table->string('path', 255);
                $table->timestamps();
                $table->unique(['script_id', 'server_id']);
            });
        }
        // Discord alerts per server.
        if (!Schema::hasTable('nodexa_server_alerts')) {
            Schema::create('nodexa_server_alerts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->unique();
                $table->text('webhook');
                $table->string('events', 190)->default('crash,offline,online,memory');
                $table->string('last_state', 20)->nullable();
                $table->timestamp('last_state_at')->nullable();
                $table->timestamp('memory_alerted_at')->nullable();
                $table->unsignedSmallInteger('failures')->default(0);
                $table->timestamps();
            });
        }
        // Rust wipe schedule per server.
        if (!Schema::hasTable('nodexa_rust_wipes')) {
            Schema::create('nodexa_rust_wipes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->unique();
                $table->string('mode', 20)->default('weekly'); // weekly, biweekly, force
                $table->unsignedTinyInteger('weekday')->default(4);
                $table->string('time', 5)->default('20:00');
                $table->boolean('blueprints')->default(false);
                $table->boolean('new_seed')->default(true);
                $table->boolean('enabled')->default(true);
                $table->string('state', 20)->default('idle'); // idle, stopping
                $table->timestamp('state_at')->nullable();
                $table->timestamp('next_at')->nullable();
                $table->timestamp('last_at')->nullable();
                $table->string('last_result', 255)->nullable();
                $table->timestamps();
            });
        }
        // Modpack installs run after the request; progress is kept here.
        if (!Schema::hasTable('nodexa_modpack_installs')) {
            Schema::create('nodexa_modpack_installs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->string('project', 64);
                $table->string('title', 190);
                $table->string('version_id', 64);
                $table->string('version_name', 120)->nullable();
                $table->string('status', 20)->default('queued'); // queued, running, done, failed
                $table->unsignedInteger('done')->default(0);
                $table->unsignedInteger('total')->default(0);
                $table->string('message', 500)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['nodexa_modpack_installs', 'nodexa_rust_wipes', 'nodexa_server_alerts', 'nodexa_script_installs', 'nodexa_script_grants', 'nodexa_scripts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
