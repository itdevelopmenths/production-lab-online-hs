<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Kunci transaksi untuk "barang mana, di gudang mana, dicatat di rak".
 * Pergerakan stok memakainya bersama; yang mengubah aturan memakainya sendirian. Tanpa ini, pergerakan
 * stok pertama suatu barang (belum ada baris `stok` untuk dikunci) bisa membaca aturan lama dan
 * meninggalkan stok tanpa lot. Ambil di awal transaksi, sebelum mengunci baris mana pun, agar tidak deadlock.
 * Hanya perlu di PostgreSQL; SQLite sudah menulis satu per satu.
 */
class KunciKlasifikasiRak
{
    private const NAMA = 'lokasi-rak.klasifikasi';

    public static function pakai(): void
    {
        self::ambil('pg_advisory_xact_lock_shared');
    }

    public static function ubah(): void
    {
        self::ambil('pg_advisory_xact_lock');
    }

    private static function ambil(string $fungsi): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select("select {$fungsi}(hashtext(?))", [self::NAMA]);
        }
    }
}
