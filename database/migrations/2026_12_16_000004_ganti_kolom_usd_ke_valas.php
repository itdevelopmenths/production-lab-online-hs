<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tabel => [nama lama => nama baru]. PO impor kini bisa USD atau EUR. */
    private const RENAME = [
        'purchase_orders' => [
            'kurs_usd' => 'kurs_valas',
            'diskon_usd' => 'diskon_valas',
            'ppn_usd' => 'ppn_valas',
            'ongkir_usd' => 'ongkir_valas',
            'adjustment_usd' => 'adjustment_valas',
            'grand_total_usd' => 'grand_total_valas',
        ],
        'purchase_order_items' => ['harga_satuan_usd' => 'harga_satuan_valas'],
        'purchase_order_termins' => [
            'nominal_usd' => 'nominal_valas',
            'nominal_dibayar_usd' => 'nominal_dibayar_valas',
        ],
        'payments' => ['nominal_usd' => 'nominal_valas', 'kurs_usd' => 'kurs_valas'],
    ];

    public function up(): void
    {
        foreach (self::RENAME as $tabel => $kolom) {
            foreach ($kolom as $lama => $baru) {
                Schema::table($tabel, fn (Blueprint $table) => $table->renameColumn($lama, $baru));
            }
        }

        Schema::table('purchase_orders', fn (Blueprint $table) => $table->string('mata_uang', 3)->nullable());
        Schema::table('purchase_order_items', fn (Blueprint $table) => $table->decimal('harga_total_valas', 15, 2)->nullable());

        $this->isiDataLama();
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('mata_uang'));
        Schema::table('purchase_order_items', fn (Blueprint $table) => $table->dropColumn('harga_total_valas'));

        foreach (self::RENAME as $tabel => $kolom) {
            foreach ($kolom as $lama => $baru) {
                Schema::table($tabel, fn (Blueprint $table) => $table->renameColumn($baru, $lama));
            }
        }
    }

    /** PO impor yang sudah ada berarti USD; total baris sama dengan qty beli x harga satuan yang tampil sekarang. */
    private function isiDataLama(): void
    {
        DB::table('purchase_orders')->where('kurs_valas', '>', 0)->update(['mata_uang' => 'USD']);

        DB::table('purchase_order_items')->whereNotNull('harga_satuan_valas')->orderBy('id')
            ->each(function ($item) {
                $qtyBeli = (float) ($item->qty_satuan_beli ?: $item->qty);

                DB::table('purchase_order_items')->where('id', $item->id)
                    ->update(['harga_total_valas' => round($qtyBeli * (float) $item->harga_satuan_valas, 2)]);
            });
    }
};
