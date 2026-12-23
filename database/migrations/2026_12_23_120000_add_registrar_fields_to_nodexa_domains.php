<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_domains', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_domains', 'registrar_id')) {
                $table->string('registrar_id', 40)->nullable();
                $table->string('owner_handle', 40)->nullable();
                $table->string('registrar_status', 20)->nullable();
                $table->string('registrar_error', 500)->nullable();
                $table->unsignedTinyInteger('registrar_attempts')->default(0);
                $table->timestamp('registrar_last_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nodexa_domains', function (Blueprint $table) {
            if (Schema::hasColumn('nodexa_domains', 'registrar_id')) {
                $table->dropColumn(['registrar_id', 'owner_handle', 'registrar_status', 'registrar_error', 'registrar_attempts', 'registrar_last_at']);
            }
        });
    }
};
