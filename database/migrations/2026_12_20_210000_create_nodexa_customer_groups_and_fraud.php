<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_customer_groups')) {
            Schema::create('nodexa_customer_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('description', 255)->nullable();
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->string('color', 7)->default('#f97316');
                $table->boolean('require_review')->default(false);
                $table->boolean('skip_fraud_check')->default(false);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('nodexa_customer_group_users')) {
            Schema::create('nodexa_customer_group_users', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->unsignedBigInteger('group_id')->index();
                $table->timestamps();
            });
        }
        Schema::table('nodexa_cart_checkouts', function (Blueprint $table) {
            if (!Schema::hasColumn('nodexa_cart_checkouts', 'fraud_status')) {
                $table->string('fraud_status', 20)->nullable()->index();
                $table->text('fraud_reasons')->nullable();
                $table->string('ip', 45)->nullable();
                $table->unsignedInteger('fraud_reviewed_by')->nullable();
                $table->timestamp('fraud_reviewed_at')->nullable();
            }
            if (!Schema::hasColumn('nodexa_cart_checkouts', 'group_discount')) {
                $table->decimal('group_discount', 12, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_customer_group_users');
        Schema::dropIfExists('nodexa_customer_groups');
        Schema::table('nodexa_cart_checkouts', function (Blueprint $table) {
            foreach (['fraud_status', 'fraud_reasons', 'ip', 'fraud_reviewed_by', 'fraud_reviewed_at', 'group_discount'] as $c) {
                if (Schema::hasColumn('nodexa_cart_checkouts', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
