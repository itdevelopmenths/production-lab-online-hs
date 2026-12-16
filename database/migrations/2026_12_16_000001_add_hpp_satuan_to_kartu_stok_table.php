<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Harga per satuan dasar untuk Stok Awal dan Mutasi Masuk berharga; selain itu null.
        Schema::table('kartu_stok', function (Blueprint $table) {
            $table->decimal('hpp_satuan', 15, 4)->nullable()->after('qty');
        });
    }

    public function down(): void
    {
        Schema::table('kartu_stok', function (Blueprint $table) {
            $table->dropColumn('hpp_satuan');
        });
    }
};
