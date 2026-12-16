<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dijalankan sebelum tabel users karena users.tenant_id merujuk ke tenants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('Kode singkat, juga prefiks nomor pesanan, mis. T01');
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);

            // Ambang status beban (dapat diubah pengelola per tenant)
            $table->unsignedSmallInteger('busy_threshold')->default(5)->comment('Pesanan aktif minimal untuk RAMAI');
            $table->unsignedSmallInteger('full_threshold')->default(10)->comment('Pesanan aktif minimal untuk PENUH');
            $table->unsignedSmallInteger('default_estimate_minutes')->default(10)->comment('Dipakai bila belum ada riwayat pesanan');

            // Data merchant pembayaran milik tenant (diisi pada Tahap 3)
            $table->string('payment_provider', 30)->nullable();
            $table->string('payment_merchant_id', 100)->nullable();
            $table->text('payment_credentials')->nullable()->comment('Terenkripsi oleh aplikasi');

            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
