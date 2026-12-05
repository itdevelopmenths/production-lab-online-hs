<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Status "parsial" dihapus: PO yang baru dibayar sebagian dihitung belum lunas.
        DB::table('purchase_orders')
            ->where('status_pembayaran', 'parsial')
            ->update(['status_pembayaran' => 'belum_lunas']);
    }

    public function down(): void
    {
        // Tidak di-rollback: baris eks-parsial tidak bisa dibedakan dari belum lunas.
    }
};
