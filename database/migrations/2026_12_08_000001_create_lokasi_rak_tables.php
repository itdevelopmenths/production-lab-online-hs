<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gudang', function (Blueprint $table) {
            $table->boolean('pakai_lokasi_rak')->default(false);
        });

        Schema::table('kategori', function (Blueprint $table) {
            $table->boolean('dicatat_di_rak')->default(false);
        });

        Schema::create('lokasi_rak', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gudang_id')->constrained('gudang')->restrictOnDelete();
            $table->string('kode', 30);
            $table->string('rak', 10)->nullable();
            $table->string('level', 10)->nullable();
            $table->string('bin', 10)->nullable();
            $table->string('tipe', 15);
            $table->boolean('is_active')->default(true);
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->unique(['gudang_id', 'kode']);
            $table->index(['gudang_id', 'tipe', 'is_active']);
        });

        // Lot tidak boleh negatif; dijaga LokasiService (CHECK tidak portabel lewat schema builder).
        Schema::create('stok_lokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gudang_id')->constrained('gudang')->restrictOnDelete();
            $table->foreignId('lokasi_id')->constrained('lokasi_rak')->restrictOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->restrictOnDelete();
            $table->date('tanggal_fifo');
            $table->string('sumber_tipe', 30);
            // String kosong, bukan NULL, agar unique index berlaku di PostgreSQL dan SQLite.
            $table->string('sumber_id', 36)->default('');
            $table->decimal('qty_sisa', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['lokasi_id', 'produk_id', 'tanggal_fifo', 'sumber_tipe', 'sumber_id'], 'uq_stok_lokasi_lot');
            $table->index(['gudang_id', 'produk_id', 'tanggal_fifo']);
        });

        Schema::create('mutasi_lokasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('waktu');
            $table->date('tanggal');
            $table->foreignId('gudang_id')->constrained('gudang')->restrictOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->restrictOnDelete();
            $table->string('jenis', 15);
            $table->foreignId('dari_lokasi_id')->nullable()->constrained('lokasi_rak')->restrictOnDelete();
            $table->foreignId('ke_lokasi_id')->nullable()->constrained('lokasi_rak')->restrictOnDelete();
            $table->decimal('qty', 15, 2);
            $table->date('tanggal_fifo');
            $table->string('sumber_tipe', 30)->nullable();
            $table->string('sumber_id', 36)->nullable();
            $table->string('referensi_tipe', 30);
            $table->string('referensi_id', 36)->nullable();
            $table->uuid('kelompok_id')->nullable();
            $table->foreignUuid('kartu_stok_id')->nullable()->constrained('kartu_stok')->restrictOnDelete();
            $table->string('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['gudang_id', 'produk_id', 'waktu']);
            $table->index('dari_lokasi_id');
            $table->index('ke_lokasi_id');
            $table->index(['referensi_tipe', 'referensi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_lokasi');
        Schema::dropIfExists('stok_lokasi');
        Schema::dropIfExists('lokasi_rak');
        Schema::table('kategori', fn (Blueprint $table) => $table->dropColumn('dicatat_di_rak'));
        Schema::table('gudang', fn (Blueprint $table) => $table->dropColumn('pakai_lokasi_rak'));
    }
};
