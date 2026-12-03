<?php

namespace App\Services\Stok;

/**
 * Konteks asal mutasi stok produk jadi untuk lapisan biaya FIFO.
 * Mutasi tanpa konteks (null) diperlakukan sebagai penyesuaian (masuk) atau FIFO biasa (keluar).
 */
final readonly class LapisanKonteks
{
    public const BATCH = 'batch';

    public const TRANSFER_KIRIM = 'transfer_kirim';

    public const TRANSFER_TERIMA = 'transfer_terima';

    public const TRANSFER_BATAL = 'transfer_batal';

    private function __construct(
        public string $jenis,
        public ?string $batchId = null,
        public ?float $hppSnapshot = null,
        public ?string $tanggalProduksi = null,
        public ?string $transferItemId = null,
        public ?float $qtyDikirim = null,
    ) {}

    public static function batch(string $batchId, float $hppSnapshot, string $tanggalProduksi): self
    {
        return new self(self::BATCH, batchId: $batchId, hppSnapshot: $hppSnapshot, tanggalProduksi: $tanggalProduksi);
    }

    public static function transferKirim(string $transferItemId): self
    {
        return new self(self::TRANSFER_KIRIM, transferItemId: $transferItemId);
    }

    public static function transferTerima(string $transferItemId, float $qtyDikirim): self
    {
        return new self(self::TRANSFER_TERIMA, transferItemId: $transferItemId, qtyDikirim: $qtyDikirim);
    }

    public static function transferBatal(string $transferItemId): self
    {
        return new self(self::TRANSFER_BATAL, transferItemId: $transferItemId);
    }
}
