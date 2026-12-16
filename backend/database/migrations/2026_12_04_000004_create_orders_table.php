<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('tables')->nullOnDelete();

            // Nomor pesanan: urutan harian per tenant, unik di level database
            $table->date('order_date');
            $table->unsignedInteger('daily_sequence');
            $table->string('order_number', 20)->comment('Mis. T03-017, tampil di layar antrean');

            // Pelanggan tanpa akun
            $table->uuid('public_token')->unique()->comment('Dipakai di URL halaman status pesanan');
            $table->string('customer_session_id', 64)->index();
            $table->string('idempotency_key', 64)->nullable()->unique()->comment('Mencegah pesanan ganda saat checkout diulang');

            $table->enum('type', ['DINE_IN', 'TAKEAWAY']);
            $table->enum('status', [
                'MENUNGGU_BAYAR', 'DIBAYAR', 'DIMASAK', 'SIAP_DIAMBIL', 'SELESAI', 'DIBATALKAN', 'KEDALUWARSA',
            ])->default('MENUNGGU_BAYAR');
            $table->unsignedInteger('total_amount')->comment('Rupiah, dihitung server dari harga menu');
            $table->unsignedSmallInteger('estimated_minutes')->nullable();

            // Jejak waktu siklus pesanan
            $table->timestamp('table_linked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cooking_started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('late_reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'order_date', 'daily_sequence']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'ready_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
