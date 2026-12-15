<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->decimal('kurs_usd', 15, 2)->nullable());

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('grand_total_usd', 15, 2)->nullable();
            $table->decimal('kurs_hpp', 15, 4)->nullable();
        });

        Schema::table('purchase_order_termins', fn (Blueprint $table) => $table->decimal('nominal_dibayar_usd', 15, 2)->default(0));

        $this->isiDataLama();
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('kurs_usd'));
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn(['grand_total_usd', 'kurs_hpp']));
        Schema::table('purchase_order_termins', fn (Blueprint $table) => $table->dropColumn('nominal_dibayar_usd'));
    }

    /** PO impor yang sudah ada: total USD, kurs bayar (= kurs PO), dan termin USD. */
    private function isiDataLama(): void
    {
        $poImpor = DB::table('purchase_orders')->where('kurs_usd', '>', 0)->get();

        foreach ($poImpor as $po) {
            $kurs = (float) $po->kurs_usd;

            $totalItem = DB::table('purchase_order_items')->where('po_id', $po->id)->whereNotNull('harga_satuan_usd')->get()
                ->sum(function ($item) {
                    $qtyBeli = (float) ($item->qty_satuan_beli ?: $item->qty);

                    return round($qtyBeli * (float) $item->harga_satuan_usd, 2);
                });

            $grandTotalUsd = round(
                $totalItem - (float) $po->diskon_usd + (float) $po->ppn_usd + (float) $po->ongkir_usd + (float) $po->adjustment_usd,
                2
            );

            DB::table('purchase_orders')->where('id', $po->id)->update(['grand_total_usd' => $grandTotalUsd]);
            DB::table('payments')->where('po_id', $po->id)->whereNotNull('nominal_usd')->whereNull('kurs_usd')->update(['kurs_usd' => $kurs]);

            foreach (DB::table('purchase_order_termins')->where('po_id', $po->id)->get() as $termin) {
                DB::table('purchase_order_termins')->where('id', $termin->id)->update([
                    'nominal_usd' => $termin->nominal_usd ?? round((float) $termin->nominal_tagihan / $kurs, 2),
                    'nominal_dibayar_usd' => round((float) $termin->nominal_dibayar / $kurs, 2),
                ]);
            }
        }
    }
};
