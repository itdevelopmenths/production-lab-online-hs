<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang_datang_rincian', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bardat_item_id')->index()->constrained('barang_datang_items')->cascadeOnDelete();
            $table->string('jenis', 20);
            $table->decimal('qty', 15, 2);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_datang_rincian');
    }
};
