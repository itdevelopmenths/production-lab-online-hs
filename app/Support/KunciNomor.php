<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class KunciNomor
{
    /**
     * Antrekan pembuatan nomor dokumen berawalan sama sampai transaksi pemanggil selesai.
     * Hanya perlu di PostgreSQL; SQLite sudah menulis satu per satu.
     */
    public static function ambil(string $awalan): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$awalan]);
        }
    }
}
