<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan notifikasi per pesanan (kelas Notifikasi pada class diagram).
 * Model: App\Models\OrderNotification (bukan fitur database notification bawaan Laravel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['PESANAN_BARU', 'STATUS_BERUBAH', 'SIAP_DIAMBIL', 'PENGINGAT_TERLAMBAT']);
            $table->enum('channel', ['WEBSOCKET', 'WEB_PUSH']);
            $table->enum('status', ['PENDING', 'TERKIRIM', 'GAGAL'])->default('PENDING');
            $table->json('payload')->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'type']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
