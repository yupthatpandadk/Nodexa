<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // People and Discord channels that get status page updates.
        if (!Schema::hasTable('nodexa_status_subscribers')) {
            Schema::create('nodexa_status_subscribers', function (Blueprint $table) {
                $table->id();
                $table->string('type', 10); // email or discord
                $table->string('email')->nullable()->index();
                $table->text('webhook')->nullable(); // encrypted Discord webhook URL
                $table->string('webhook_hash', 64)->nullable()->index();
                $table->string('token', 64)->unique();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('last_sent_at')->nullable();
                $table->unsignedSmallInteger('failures')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_status_subscribers');
    }
};
