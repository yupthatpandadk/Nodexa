<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_domain_tlds')) {
            Schema::create('nodexa_domain_tlds', function (Blueprint $table) {
                $table->string('tld', 40)->primary();
                $table->decimal('register_price', 10, 2);
                $table->decimal('renew_price', 10, 2);
                $table->decimal('transfer_price', 10, 2)->default(0);
                $table->boolean('enabled')->default(true);
                $table->unsignedSmallInteger('sort')->default(100);
                $table->timestamps();
            });
            $now = now();
            foreach ([['dk', 79, 79, 0, 1], ['com', 109, 119, 109, 2], ['eu', 69, 79, 69, 3], ['net', 129, 139, 129, 4], ['org', 119, 129, 119, 5], ['gg', 649, 649, 649, 6]] as [$tld, $reg, $renew, $transfer, $sort]) {
                DB::table('nodexa_domain_tlds')->insert(['tld' => $tld, 'register_price' => $reg, 'renew_price' => $renew, 'transfer_price' => $transfer, 'enabled' => false, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (!Schema::hasTable('nodexa_domains')) {
            Schema::create('nodexa_domains', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();
                $table->string('domain', 253)->index();
                $table->string('tld', 40);
                $table->string('type', 10)->default('register');
                // awaiting_payment, pending, active, expired, cancelled
                $table->string('status', 20)->default('awaiting_payment')->index();
                // register, transfer or renew when an admin must act at the registrar
                $table->string('action_required', 10)->nullable()->index();
                $table->unsignedTinyInteger('years')->default(1);
                $table->decimal('recurring_amount', 10, 2)->default(0);
                $table->boolean('auto_renew')->default(true);
                $table->text('nameservers')->nullable();
                $table->text('epp_code')->nullable();
                $table->string('notes', 1000)->nullable();
                $table->unsignedBigInteger('invoice_id')->nullable()->index();
                $table->unsignedBigInteger('renewal_invoice_id')->nullable()->index();
                $table->timestamp('registered_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_domains');
        Schema::dropIfExists('nodexa_domain_tlds');
    }
};
