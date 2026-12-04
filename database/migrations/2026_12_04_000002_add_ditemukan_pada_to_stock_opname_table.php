<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            // Tanggal selisih pertama kali dicatat; baris opname dibuat ulang tiap simpan sehingga created_at bergeser.
            $table->timestamp('ditemukan_pada')->nullable();
        });

        DB::table('stock_opname')->whereNotNull('alasan')->update(['ditemukan_pada' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            $table->dropColumn('ditemukan_pada');
        });
    }
};
