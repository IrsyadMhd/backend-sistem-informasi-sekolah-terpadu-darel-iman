<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_wallet_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id')->unique();
            $table->boolean('is_wallet_active')->default(true);
            $table->unsignedBigInteger('default_daily_limit')->default(25000);
            $table->unsignedBigInteger('default_per_tx_limit')->nullable();
            $table->unsignedBigInteger('max_parent_request_limit')->nullable();
            $table->boolean('allow_parent_limit_request')->default(true);
            $table->uuid('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('unit_id')->references('id')->on('education_units')->cascadeOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('student_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('student_id')->unique();
            $table->uuid('unit_id')->nullable()->index();
            $table->unsignedBigInteger('balance')->default(0);
            $table->unsignedBigInteger('daily_limit_override')->nullable();
            $table->unsignedBigInteger('per_tx_limit_override')->nullable();
            $table->boolean('is_frozen')->default(false);
            $table->string('frozen_reason')->nullable();
            $table->uuid('limit_updated_by')->nullable();
            $table->timestamp('limit_updated_at')->nullable();
            $table->timestamps();

            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('unit_id')->references('id')->on('education_units')->nullOnDelete();
            $table->foreign('limit_updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('wallet_limit_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('student_id')->index();
            $table->uuid('unit_id')->nullable()->index();
            $table->uuid('requested_by');
            $table->unsignedBigInteger('requested_daily_limit');
            $table->unsignedBigInteger('requested_per_tx_limit')->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 24)->default('PENDING')->index();
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('unit_id')->references('id')->on('education_units')->nullOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('wallet_topups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('student_id')->index();
            $table->uuid('requested_by')->nullable();
            $table->string('nis_pembayaran', 64)->index();
            $table->string('ref_partner', 64)->unique();
            $table->unsignedBigInteger('sipdei_topup_id')->nullable()->index();
            $table->string('bank', 16)->default('BSI');
            $table->string('nomor_va', 64)->nullable();
            $table->string('kode_biller', 32)->nullable();
            $table->unsignedBigInteger('nominal');
            $table->string('status', 32)->default('MENUNGGU')->index();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('panduan_url')->nullable();
            $table->json('raw_response')->nullable();
            $table->json('webhook_payload')->nullable();
            $table->timestamps();

            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('wallet_id')->index();
            $table->uuid('student_id')->index();
            $table->string('type', 32)->index(); // TOPUP, PURCHASE, REVERSAL, VOID, ADJUSTMENT
            $table->string('direction', 16); // CREDIT, DEBIT
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance_before');
            $table->unsignedBigInteger('balance_after');
            $table->string('reference_no', 100)->nullable()->unique();
            $table->string('merchant_name', 100)->nullable();
            $table->string('cashier_name', 100)->nullable();
            $table->string('scan_method', 32)->nullable(); // QRCODE, RFID, NIS, SYSTEM
            $table->string('description', 255);
            $table->json('items')->nullable();
            $table->string('status', 32)->default('SUCCESS');
            $table->uuid('related_topup_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('transacted_at')->index();
            $table->timestamps();

            $table->foreign('wallet_id')->references('id')->on('student_wallets')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('related_topup_id')->references('id')->on('wallet_topups')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('wallet_webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('sipdei_topup_id')->index();
            $table->string('event', 64);
            $table->string('delivery_id', 100)->nullable();
            $table->json('payload');
            $table->timestamp('processed_at');
            $table->timestamps();

            $table->unique(['sipdei_topup_id', 'event'], 'wallet_webhook_topup_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_webhook_deliveries');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallet_topups');
        Schema::dropIfExists('wallet_limit_requests');
        Schema::dropIfExists('student_wallets');
        Schema::dropIfExists('unit_wallet_settings');
    }
};

