<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nodexa_discord_links')) {
            return;
        }

        Schema::create('nodexa_discord_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('discord_id', 32)->unique();
            $table->string('username', 100)->nullable();
            $table->boolean('dm_enabled')->default(true);
            $table->boolean('has_role')->default(false);
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_discord_links');
    }
};
