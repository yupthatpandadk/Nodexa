<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nodexa_announcements')) {
            Schema::create('nodexa_announcements', function (Blueprint $table) {
                $table->id();
                $table->string('title', 160);
                $table->string('slug', 180)->unique();
                $table->string('excerpt', 300)->nullable();
                $table->longText('body');
                $table->boolean('published')->default(false);
                $table->boolean('pinned')->default(false);
                $table->timestamp('published_at')->nullable()->index();
                $table->unsignedInteger('author_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nodexa_email_logs')) {
            Schema::create('nodexa_email_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->nullable()->index();
                $table->string('recipient', 255);
                $table->string('cc', 1000)->nullable();
                $table->string('subject', 255);
                $table->string('category', 20)->default('general');
                $table->boolean('redacted')->default(false);
                // Encrypted, because customer mails can contain personal data.
                $table->longText('body_encrypted')->nullable();
                $table->timestamp('sent_at')->index();
            });
        }

        if (!Schema::hasTable('nodexa_account_contacts')) {
            Schema::create('nodexa_account_contacts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();
                $table->string('name', 120);
                $table->string('email', 191);
                $table->string('phone', 40)->nullable();
                $table->string('title', 80)->nullable();
                $table->boolean('notify_billing')->default(false);
                $table->boolean('notify_support')->default(false);
                $table->boolean('notify_services')->default(false);
                $table->timestamps();
                $table->unique(['user_id', 'email']);
            });
        }

        if (!Schema::hasTable('nodexa_quotes')) {
            Schema::create('nodexa_quotes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();
                $table->string('number', 40)->unique();
                $table->string('subject', 160);
                // draft, sent, accepted, declined, expired
                $table->string('status', 20)->default('draft')->index();
                $table->text('notes')->nullable();
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('total', 12, 2)->default(0);
                $table->string('currency', 3)->default('DKK');
                $table->date('valid_until')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('declined_at')->nullable();
                $table->string('decline_reason', 500)->nullable();
                $table->unsignedBigInteger('invoice_id')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nodexa_quote_items')) {
            Schema::create('nodexa_quote_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quote_id')->index();
                $table->string('description', 255);
                $table->decimal('quantity', 10, 2)->default(1);
                $table->decimal('unit_price', 12, 2)->default(0);
                $table->decimal('total', 12, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nodexa_quote_items');
        Schema::dropIfExists('nodexa_quotes');
        Schema::dropIfExists('nodexa_account_contacts');
        Schema::dropIfExists('nodexa_email_logs');
        Schema::dropIfExists('nodexa_announcements');
    }
};
