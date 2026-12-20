<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_credit_notes')) {
            Schema::create('nodexa_credit_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->unsignedInteger('user_id')->index();
                $table->string('number', 40)->unique();
                $table->decimal('total', 12, 2);
                $table->decimal('vat_rate', 5, 2)->nullable();
                $table->decimal('vat_amount', 12, 2)->nullable();
                $table->string('currency', 3)->default('DKK');
                $table->string('reason', 500)->nullable();
                // wallet, stripe, bank_transfer, none
                $table->string('refund_method', 20)->default('none');
                $table->string('refund_reference', 120)->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('nodexa_credit_note_items')) {
            Schema::create('nodexa_credit_note_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('credit_note_id')->index();
                $table->string('description', 255);
                $table->decimal('quantity', 10, 2)->default(1);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('total', 12, 2);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_credit_note_items');
        Schema::dropIfExists('nodexa_credit_notes');
    }
};
