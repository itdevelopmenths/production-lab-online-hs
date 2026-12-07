<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gudang', function (Blueprint $table) {
            // Dicetak di blok Ship To pada PO dan di Surat Jalan.
            $table->text('alamat')->nullable();
            $table->string('pic_nama', 100)->nullable();
            $table->string('pic_telepon', 30)->nullable();
            $table->string('jam_bongkar', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gudang', function (Blueprint $table) {
            $table->dropColumn(['alamat', 'pic_nama', 'pic_telepon', 'jam_bongkar']);
        });
    }
};
