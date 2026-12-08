<?php

namespace App\Services\Lokasi;

/** Dari mana / ke mana sebuah mutasi stok barang rak. */
final readonly class LokasiKonteks
{
    public const MASUK = 'masuk';

    public const PENERIMAAN = 'penerimaan';

    public const DARI_LOKASI = 'dari_lokasi';

    public const DARI_LOT = 'dari_lot';

    public const DARI_SUMBER = 'dari_sumber';

    public const BATAL_TRANSFER = 'batal_transfer';

    public const ARAH_MASUK = [self::MASUK, self::PENERIMAAN, self::BATAL_TRANSFER];

    /** @param array<int, float> $ambil */
    private function __construct(
        public string $jenis,
        public ?int $lokasiId = null,
        public ?string $tanggalFifo = null,
        public string $sumberTipe = '',
        public string $sumberId = '',
        public array $ambil = [],
    ) {}

    public static function masuk(int $lokasiId, string $tanggalFifo, string $sumberTipe = 'mutasi_manual', string $sumberId = ''): self
    {
        return new self(self::MASUK, lokasiId: $lokasiId, tanggalFifo: $tanggalFifo, sumberTipe: $sumberTipe, sumberId: $sumberId);
    }

    /** Barang masuk ke Area Penerimaan gudang tujuan. */
    public static function penerimaan(string $tanggalFifo, string $sumberTipe, string $sumberId): self
    {
        return new self(self::PENERIMAAN, tanggalFifo: $tanggalFifo, sumberTipe: $sumberTipe, sumberId: $sumberId);
    }

    /** Ambil lot tertua di satu lokasi. */
    public static function dariLokasi(int $lokasiId): self
    {
        return new self(self::DARI_LOKASI, lokasiId: $lokasiId);
    }

    /** @param array<int, float> $ambil [stok_lokasi_id => qty] */
    public static function dariLot(array $ambil): self
    {
        return new self(self::DARI_LOT, ambil: $ambil);
    }

    /** Ambil dari lot Area Penerimaan yang berasal dari baris dokumen ini. */
    public static function dariSumber(string $sumberTipe, string $sumberId): self
    {
        return new self(self::DARI_SUMBER, sumberTipe: $sumberTipe, sumberId: $sumberId);
    }

    public static function batalTransfer(string $transferItemId): self
    {
        return new self(self::BATAL_TRANSFER, sumberTipe: 'transfer_item', sumberId: $transferItemId);
    }
}
