<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penanda barang masuk free/bonus; baris lama tetap false.
        Schema::table('kartu_stok', function (Blueprint $table) {
            $table->boolean('is_free')->default(false)->after('tipe');
        });
    }

    public function down(): void
    {
        Schema::table('kartu_stok', function (Blueprint $table) {
            $table->dropColumn('is_free');
        });
    }
};
