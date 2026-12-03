<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lapisan biaya FIFO produk jadi. `id` autoincrement berfungsi sebagai urutan buat (seq).
        Schema::create('stok_lapisan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $table->foreignId('gudang_id')->constrained('gudang')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->nullable()->constrained('batch_produksi')->nullOnDelete();
            // batch / transfer / saldo_awal / penyesuaian
            $table->string('sumber', 20);
            $table->date('tanggal_produksi');
            $table->decimal('qty_awal', 18, 4);
            $table->decimal('qty_sisa', 18, 4);
            $table->decimal('hpp_satuan', 18, 4);
            $table->timestamps();

            $table->index(['produk_id', 'gudang_id', 'tanggal_produksi'], 'idx_lapisan_produk_gudang_tgl');
            $table->index('batch_id', 'idx_lapisan_batch');
        });

        Schema::create('stok_lapisan_pemakaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lapisan_id')->nullable()->constrained('stok_lapisan')->nullOnDelete();
            $table->foreignUuid('kartu_stok_id')->constrained('kartu_stok')->cascadeOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('hpp_satuan', 18, 4)->nullable();
            $table->foreignUuid('transfer_item_id')->nullable()->constrained('transfer_items')->nullOnDelete();
            $table->timestamp('dipulihkan_pada')->nullable();
            $table->timestamps();

            $table->index('lapisan_id', 'idx_pemakaian_lapisan');
            $table->index('transfer_item_id', 'idx_pemakaian_transfer_item');
            $table->index('kartu_stok_id', 'idx_pemakaian_kartu_stok');
        });

        Schema::table('batch_produksi_outputs', function (Blueprint $table) {
            $table->decimal('hpp_snapshot', 18, 4)->nullable();
        });

        Schema::table('alokasi_bahan', function (Blueprint $table) {
            $table->decimal('hpp_satuan', 18, 4)->nullable();
        });

        Schema::table('batch_produksi', function (Blueprint $table) {
            $table->decimal('biaya_bahan_resep', 18, 4)->nullable();
            $table->decimal('biaya_bahan_tambahan', 18, 4)->nullable();
            $table->boolean('biaya_lengkap')->nullable();
            $table->boolean('biaya_estimasi')->default(false);
        });

        Schema::table('requests', function (Blueprint $table) {
            $table->boolean('is_bahan_tambahan')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropColumn('is_bahan_tambahan');
        });

        Schema::table('batch_produksi', function (Blueprint $table) {
            $table->dropColumn(['biaya_bahan_resep', 'biaya_bahan_tambahan', 'biaya_lengkap', 'biaya_estimasi']);
        });

        Schema::table('alokasi_bahan', function (Blueprint $table) {
            $table->dropColumn('hpp_satuan');
        });

        Schema::table('batch_produksi_outputs', function (Blueprint $table) {
            $table->dropColumn('hpp_snapshot');
        });

        Schema::dropIfExists('stok_lapisan_pemakaian');
        Schema::dropIfExists('stok_lapisan');
    }
};
