<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A customer's saved card for automatic payment of invoices.
        if (!Schema::hasTable('nodexa_payment_methods')) {
            Schema::create('nodexa_payment_methods', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->string('stripe_customer_id', 64);
                $table->string('stripe_payment_method_id', 64)->nullable();
                $table->string('brand', 30)->nullable();
                $table->string('last4', 4)->nullable();
                $table->unsignedTinyInteger('exp_month')->nullable();
                $table->unsignedSmallInteger('exp_year')->nullable();
                $table->boolean('autopay')->default(false);
                $table->string('setup_session_id', 120)->nullable();
                $table->timestamps();
            });
        }
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_invoices', 'autopay_attempts')) {
                $table->unsignedTinyInteger('autopay_attempts')->default(0);
                $table->timestamp('autopay_last_at')->nullable();
                $table->string('autopay_error', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_payment_methods');
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            if (Schema::hasColumn('nodexa_invoices', 'autopay_attempts')) {
                $table->dropColumn(['autopay_attempts', 'autopay_last_at', 'autopay_error']);
            }
        });
    }
};
