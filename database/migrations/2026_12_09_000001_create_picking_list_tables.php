<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfer_items', function (Blueprint $table) {
            // Qty yang diminta sebelum disesuaikan dengan stok rak.
            $table->decimal('qty_diminta', 15, 2)->nullable();
        });

        Schema::create('picking_list', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('no_picking', 30)->unique();
            $table->foreignUuid('transfer_id')->unique()->constrained('transfers')->restrictOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('requests')->nullOnDelete();
            $table->foreignId('gudang_id')->constrained('gudang')->restrictOnDelete();
            $table->string('status', 15);
            $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dicetak_pada')->nullable();
            $table->unsignedSmallInteger('jumlah_cetak')->default(0);
            $table->string('alasan_batal')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['gudang_id', 'status']);
        });

        Schema::create('picking_list_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('picking_list_id')->constrained('picking_list')->cascadeOnDelete();
            $table->foreignUuid('transfer_item_id')->constrained('transfer_items')->restrictOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->restrictOnDelete();
            // Lot dihapus saat lokasi rak dinonaktifkan; riwayat picking harus tetap ada.
            $table->foreignId('stok_lokasi_id')->nullable()->constrained('stok_lokasi')->nullOnDelete();
            $table->foreignId('lokasi_id')->constrained('lokasi_rak')->restrictOnDelete();
            $table->date('tanggal_fifo');
            $table->string('sumber_tipe', 30)->default('');
            $table->string('sumber_id', 36)->default('');
            $table->unsignedSmallInteger('urutan');
            $table->string('metode', 10);
            $table->decimal('qty_rekomendasi', 15, 2);
            $table->decimal('qty_ambil', 15, 2);
            $table->string('alasan_override')->nullable();
            $table->timestamps();

            $table->index('stok_lokasi_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('picking_list_items');
        Schema::dropIfExists('picking_list');

        Schema::table('transfer_items', function (Blueprint $table) {
            $table->dropColumn('qty_diminta');
        });
    }
};
