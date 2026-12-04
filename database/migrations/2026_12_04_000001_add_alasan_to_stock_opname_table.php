<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            // Alasan selisih pemakaian; 'penguapan' ditampilkan di menu Barang Rusak.
            $table->string('alasan', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            $table->dropColumn('alasan');
        });
    }
};
