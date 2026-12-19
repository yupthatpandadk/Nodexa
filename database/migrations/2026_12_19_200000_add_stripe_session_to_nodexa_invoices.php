<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Customers can now pay invoices by card. The open Stripe Checkout Session is
 * stored on the invoice so a retry reuses it and the webhook can match it.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_invoices', 'stripe_session_id')) {
                $table->string('stripe_session_id', 191)->nullable()->index();
            }
            if (!Schema::hasColumn('nodexa_invoices', 'stripe_payment_intent_id')) {
                $table->string('stripe_payment_intent_id', 191)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nodexa_invoices', function (Blueprint $table) {
            if (Schema::hasColumn('nodexa_invoices', 'stripe_session_id')) {
                $table->dropIndex(['stripe_session_id']);
                $table->dropColumn('stripe_session_id');
            }
            if (Schema::hasColumn('nodexa_invoices', 'stripe_payment_intent_id')) {
                $table->dropColumn('stripe_payment_intent_id');
            }
        });
    }
};
