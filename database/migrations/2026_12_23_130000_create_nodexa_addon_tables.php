<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Subdomains made through the Subdomæner addon.
        if (!Schema::hasTable('nodexa_subdomains')) {
            Schema::create('nodexa_subdomains', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->string('name', 63);
                $table->string('domain', 190);
                $table->string('target', 190);
                $table->unsignedInteger('port')->nullable();
                $table->text('record_ids')->nullable();
                $table->timestamps();
                $table->unique(['name', 'domain']);
            });
        }
        // FiveM resources installed from GitHub.
        if (!Schema::hasTable('nodexa_fivem_resources')) {
            Schema::create('nodexa_fivem_resources', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->string('name', 100);
                $table->string('repo', 140);
                $table->string('version', 80)->nullable();
                $table->string('path', 255);
                $table->timestamps();
                $table->unique(['server_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_fivem_resources');
        Schema::dropIfExists('nodexa_subdomains');
    }
};
