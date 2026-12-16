<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

/**
 * Dijadwalkan tiap menit (bootstrap/app.php -> withSchedule):
 * - menanyakan status transaksi PENDING ke penyedia (cadangan bila webhook tidak sampai)
 * - mengedaluwarsakan pesanan yang melewati batas waktu pembayaran
 */
class SyncPayments extends Command
{
    protected $signature = 'kantin:sinkron-pembayaran';

    protected $description = 'Sinkronkan status pembayaran PENDING dan kedaluwarsakan pesanan yang tidak dibayar';

    public function handle(PaymentService $payments): int
    {
        $result = $payments->reconcile();
        $this->info("Dicek: {$result['checked']} transaksi, pesanan kedaluwarsa: {$result['expired_orders']}.");

        return self::SUCCESS;
    }
}
