<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            // Penanda baris aturan "Terpakai mengikuti BOM"; baris lama tetap false dan tidak dihitung ulang.
            $table->boolean('ikut_bom')->default(false)->after('qty_kembali');
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            $table->dropColumn('ikut_bom');
        });
    }
};
