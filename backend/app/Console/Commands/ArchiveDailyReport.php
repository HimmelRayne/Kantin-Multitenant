<?php

namespace App\Console\Commands;

use App\Services\ReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Mengisi arsip operational_reports. Dijadwalkan tiap malam untuk "kemarin" dan
 * "kemarin lusa" (agar pesanan yang baru selesai lewat tengah malam ikut tercatat).
 */
class ArchiveDailyReport extends Command
{
    protected $signature = 'kantin:rekap-harian
        {--tanggal= : Tanggal lokal YYYY-MM-DD (bawaan: kemarin)}
        {--dari= : Awal rentang YYYY-MM-DD}
        {--sampai= : Akhir rentang YYYY-MM-DD}';

    protected $description = 'Simpan rekap operasional harian per tenant ke tabel operational_reports';

    public function handle(ReportService $reports): int
    {
        $timezone = (string) config('kantin.timezone');
        $yesterday = now($timezone)->subDay()->toDateString();

        try {
            $from = $this->option('dari') ?: ($this->option('tanggal') ?: $yesterday);
            $to = $this->option('sampai') ?: ($this->option('tanggal') ?: $from);
            $from = Carbon::createFromFormat('!Y-m-d', $from)->toDateString();
            $to = Carbon::createFromFormat('!Y-m-d', $to)->toDateString();
        } catch (\Throwable) {
            $this->error('Format tanggal harus YYYY-MM-DD.');

            return self::INVALID;
        }

        if ($from > $to) {
            $this->error('--dari harus sebelum --sampai.');

            return self::INVALID;
        }

        foreach ($reports->dates($from, $to) as $date) {
            $saved = $reports->archiveDay($date);
            $this->line(sprintf('%s: %d tenant, %d pesanan, Rp %s', $date, $saved->count(),
                $saved->sum('total_orders'), number_format($saved->sum('total_revenue'), 0, ',', '.')));
        }

        return self::SUCCESS;
    }
}
