<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekap harian per tenant (diisi oleh job laporan pada Tahap 4).
 * Rekap seluruh kantin dihitung dengan menjumlahkan baris per tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->date('report_date');
            $table->unsignedInteger('total_orders')->default(0);
            $table->unsignedInteger('completed_orders')->default(0);
            $table->unsignedInteger('cancelled_orders')->default(0);
            $table->unsignedInteger('expired_orders')->default(0);
            $table->unsignedBigInteger('total_revenue')->default(0);
            $table->unsignedInteger('avg_processing_seconds')->nullable();
            $table->unsignedInteger('median_processing_seconds')->nullable();
            $table->unsignedTinyInteger('busiest_hour')->nullable()->comment('0-23');
            $table->json('hourly_orders')->nullable()->comment('Jumlah pesanan per jam, indeks 0-23');
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'report_date']);
            $table->index('report_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_reports');
    }
};
