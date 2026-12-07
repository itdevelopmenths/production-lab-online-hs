<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            // NULL menandai baris format lama (pemakaian_aktual masih termasuk loss).
            $table->decimal('qty_loss', 15, 2)->nullable()->after('pemakaian_aktual');
            $table->decimal('qty_kembali', 15, 2)->nullable()->after('qty_loss');
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname', function (Blueprint $table) {
            $table->dropColumn(['qty_loss', 'qty_kembali']);
        });
    }
};
