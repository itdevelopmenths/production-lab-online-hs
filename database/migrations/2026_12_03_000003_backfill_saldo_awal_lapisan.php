<?php

use App\Services\Stok\BatchBiayaService;
use App\Services\Stok\SaldoAwalLapisanService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Backfill data: aman pada DB kosong (tanpa stok/batch keduanya no-op).
        app(SaldoAwalLapisanService::class)->jalankan();
        app(BatchBiayaService::class)->backfillBatchRelease();
    }

    public function down(): void
    {
        // Tabel lapisan dihapus oleh migrasi 2026_12_03_000001.
    }
};
