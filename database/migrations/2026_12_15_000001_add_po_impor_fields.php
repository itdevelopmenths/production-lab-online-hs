<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier', function (Blueprint $table) {
            $table->string('email', 150)->nullable();
            $table->string('port_of_loading', 150)->nullable();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('kurs_usd', 15, 2)->nullable();
            $table->decimal('diskon_usd', 15, 2)->nullable();
            $table->decimal('ppn_usd', 15, 2)->nullable();
            $table->decimal('ongkir_usd', 15, 2)->nullable();
            $table->decimal('adjustment_usd', 15, 2)->nullable();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->decimal('harga_satuan_usd', 15, 4)->nullable();
        });

        Schema::table('purchase_order_termins', fn (Blueprint $table) => $table->decimal('nominal_usd', 15, 2)->nullable());
        Schema::table('payments', fn (Blueprint $table) => $table->decimal('nominal_usd', 15, 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('supplier', fn (Blueprint $table) => $table->dropColumn(['email', 'port_of_loading']));
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn(['kurs_usd', 'diskon_usd', 'ppn_usd', 'ongkir_usd', 'adjustment_usd']));
        Schema::table('purchase_order_items', fn (Blueprint $table) => $table->dropColumn('harga_satuan_usd'));
        Schema::table('purchase_order_termins', fn (Blueprint $table) => $table->dropColumn('nominal_usd'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('nominal_usd'));
    }
};
