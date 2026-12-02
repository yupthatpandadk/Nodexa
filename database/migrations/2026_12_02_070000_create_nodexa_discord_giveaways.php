<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_discord_giveaways')) {
            Schema::create('nodexa_discord_giveaways', function (Blueprint $table) {
                $table->id();
                $table->string('prize', 200);
                $table->text('description')->nullable();
                $table->unsignedSmallInteger('winners')->default(1);
                $table->unsignedInteger('credit_cents')->default(0);
                $table->string('requirement', 20)->default('linked'); // none | linked | customer
                $table->string('channel_id', 32);
                $table->string('message_id', 32)->nullable();
                $table->timestamp('ends_at')->index();
                $table->string('status', 20)->default('running')->index(); // running | ended | cancelled
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nodexa_discord_giveaway_entries')) {
            Schema::create('nodexa_discord_giveaway_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('giveaway_id')->constrained('nodexa_discord_giveaways')->cascadeOnDelete();
                $table->string('discord_id', 32);
                $table->string('username', 100)->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->boolean('won')->default(false);
                $table->timestamp('credited_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['giveaway_id', 'discord_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_discord_giveaway_entries');
        Schema::dropIfExists('nodexa_discord_giveaways');
    }
};
