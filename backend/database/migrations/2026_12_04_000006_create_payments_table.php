<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu pesanan dapat memiliki beberapa percobaan pembayaran (mis. QRIS kedaluwarsa lalu
 * dibuat ulang), tetapi hanya satu yang boleh BERHASIL (dijaga di service layer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('merchant_reference', 64)->unique()->comment('ID transaksi dari sistem kita ke penyedia');
            $table->string('provider_reference', 100)->nullable()->comment('ID transaksi dari penyedia');
            $table->unsignedInteger('amount');
            $table->enum('status', ['PENDING', 'BERHASIL', 'GAGAL', 'KEDALUWARSA', 'DIBATALKAN'])->default('PENDING');
            $table->text('qr_string')->nullable();
            $table->string('qr_image_url', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('provider_payload')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
            $table->index(['order_id', 'status']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
