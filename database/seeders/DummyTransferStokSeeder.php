<?php

namespace Database\Seeders;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\Transfer;
use App\Models\User;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Data dummy stok + transfer untuk demo/QA (bukan bagian DatabaseSeeder).
 *
 *   php artisan db:seed --class=DummyTransferStokSeeder
 *
 * Idempotent: berhenti jika sudah ada transfer berkatalog "[DUMMY]".
 * Semua mutasi stok lewat StokService / TransferService agar kartu stok konsisten.
 */
class DummyTransferStokSeeder extends Seeder
{
    private const MARK = '[DUMMY]';

    public function run(StokService $stok, TransferService $transfers): void
    {
        if (Transfer::where('catatan', 'like', self::MARK.'%')->exists()) {
            $this->command?->warn('Data dummy transfer sudah ada, dilewati.');

            return;
        }

        $g = Gudang::whereIn('kode', ['GD-PUSAT', 'GD-OPS', 'FF-PUSAT', 'FF-SBY', 'FF-SOLO'])->get()->keyBy('kode');
        $u = User::with('roles')->whereIn('email', [
            'gudang@heavenscent.id', 'manager@heavenscent.id',
            'operasional@heavenscent.id', 'fulfillment@heavenscent.id',
        ])->get()->keyBy('email');

        if ($g->count() < 5 || $u->count() < 4) {
            $this->command?->error('Gudang/User dasar belum ada. Jalankan db:seed dulu.');

            return;
        }

        $creator = $u['gudang@heavenscent.id'];
        $receiverFor = [
            'GD-PUSAT' => $u['manager@heavenscent.id'],
            'GD-OPS' => $u['operasional@heavenscent.id'],
            'FF-PUSAT' => $u['fulfillment@heavenscent.id'],
            'FF-SBY' => $u['fulfillment@heavenscent.id'],
            'FF-SOLO' => $u['fulfillment@heavenscent.id'],
        ];

        $bahan = Produk::whereIn('tipe', ['bahan', 'kemas'])->orderBy('sku')->limit(10)->get();
        $jadi = Produk::where('tipe', 'produk_jadi')->orderBy('sku')->limit(10)->get();

        if ($bahan->count() < 4 || $jadi->count() < 4) {
            $this->command?->error('Produk bahan/kemas/produk jadi kurang.');

            return;
        }

        mt_srand(20261126);
        Auth::setUser($creator);

        // ===== Stok awal =====
        $tgl = now()->subDays(75);
        foreach ($bahan as $p) {
            $stok->masuk($p->id, $g['GD-PUSAT']->id, mt_rand(20, 200) * 500, 'mutasi_manual', null, self::MARK.' Saldo awal', $tgl);
            $stok->masuk($p->id, $g['GD-OPS']->id, mt_rand(5, 40) * 100, 'mutasi_manual', null, self::MARK.' Saldo awal', $tgl);
        }
        foreach ($jadi as $p) {
            $stok->masuk($p->id, $g['FF-PUSAT']->id, mt_rand(50, 300) * 10, 'mutasi_manual', null, self::MARK.' Saldo awal', $tgl);
            $stok->masuk($p->id, $g['FF-SBY']->id, mt_rand(10, 80) * 10, 'mutasi_manual', null, self::MARK.' Saldo awal', $tgl);
            $stok->masuk($p->id, $g['FF-SOLO']->id, mt_rand(10, 60) * 10, 'mutasi_manual', null, self::MARK.' Saldo awal', $tgl);
        }

        // ===== Skenario transfer =====
        // [jenis, asal, tujuan, set produk, status akhir, hari lalu, jumlah item, rasio rusak]
        $scenarios = [
            ['pemenuhan_request_bahan', 'GD-PUSAT', 'GD-OPS', 'b', 'selesai', 58, 3, 0],
            ['pemenuhan_request_bahan', 'GD-PUSAT', 'GD-OPS', 'b', 'selesai', 44, 2, 0.04],
            ['pemenuhan_request_bahan', 'GD-PUSAT', 'GD-OPS', 'b', 'dikirim', 3, 2, 0],
            ['retur_bahan', 'GD-OPS', 'GD-PUSAT', 'b', 'selesai', 37, 1, 0.1],
            ['retur_bahan', 'GD-OPS', 'GD-PUSAT', 'b', 'draft', 1, 2, 0],
            ['kirim_produk_jadi', 'FF-PUSAT', 'FF-SBY', 'j', 'selesai', 51, 3, 0],
            ['kirim_produk_jadi', 'FF-PUSAT', 'FF-SOLO', 'j', 'selesai', 30, 2, 0.05],
            ['kirim_produk_jadi', 'FF-PUSAT', 'FF-SBY', 'j', 'selesai', 16, 3, 0.02],
            ['kirim_produk_jadi', 'FF-PUSAT', 'FF-SOLO', 'j', 'dikirim', 2, 2, 0],
            ['antar_fulfillment', 'FF-SBY', 'FF-SOLO', 'j', 'selesai', 22, 1, 0],
            ['antar_fulfillment', 'FF-SOLO', 'FF-SBY', 'j', 'dibatalkan', 12, 2, 0],
            ['retur_produk_jadi', 'FF-SBY', 'FF-PUSAT', 'j', 'selesai', 9, 2, 0.15],
            ['retur_produk_jadi', 'FF-SOLO', 'FF-PUSAT', 'j', 'dibatalkan', 6, 1, 0],
            ['kirim_produk_jadi', 'FF-PUSAT', 'FF-SBY', 'j', 'draft', 0, 2, 0],
        ];

        $defectNotes = ['Botol pecah saat pengiriman', 'Segel rusak / kemasan penyok', 'Cacat produksi, tutup longgar'];

        foreach ($scenarios as $i => [$jenis, $asal, $tujuan, $set, $status, $hari, $nItems, $rasioRusak]) {
            Auth::setUser($creator);
            $pool = $set === 'b' ? $bahan : $jadi;
            $picked = $pool->shuffle()->take($nItems)->values();

            $transfer = Transfer::create([
                'no_transaksi' => $transfers->nextNoTransaksi(),
                'jenis' => $jenis,
                'gudang_asal_id' => $g[$asal]->id,
                'gudang_tujuan_id' => $g[$tujuan]->id,
                'status' => 'draft',
                'catatan' => self::MARK.' Transfer contoh #'.($i + 1),
                'created_by' => $creator->id,
            ]);

            foreach ($picked as $k => $p) {
                // Item pertama transfer #3 sengaja pecahan untuk uji format qty.
                $qty = ($i === 2 && $k === 0) ? 1250.5 : ($set === 'b' ? mt_rand(1, 20) * 50 : mt_rand(1, 20) * 5);
                $transfer->items()->create([
                    'produk_id' => $p->id,
                    'qty_dikirim' => $qty,
                    'qty_rusak' => 0,
                ]);
            }

            if (in_array($status, ['dikirim', 'selesai'], true) || ($status === 'dibatalkan' && $i === 10)) {
                $transfers->ship($transfer, $creator);
            }

            if ($status === 'selesai') {
                $transfer->load('items');
                $payload = [];
                foreach ($transfer->items as $n => $item) {
                    $dikirim = (float) $item->qty_dikirim;
                    $rusak = $rasioRusak > 0 && $n === 0 ? round($dikirim * $rasioRusak, 0) : 0;
                    $payload[] = [
                        'id' => $item->id,
                        'qty_baik' => $dikirim - $rusak,
                        'qty_rusak' => $rusak,
                        'keterangan_rusak' => $rusak > 0 ? $defectNotes[$i % 3] : null,
                    ];
                }
                $transfers->receive($transfer, ['items' => $payload], $receiverFor[$tujuan]);
            }

            if ($status === 'dibatalkan') {
                $transfers->cancel($transfer, $creator, self::MARK.' Dibatalkan: salah gudang tujuan / permintaan berubah');
            }

            $this->backdate($transfer->fresh(), $hari);
        }

        Auth::logout();
        $this->command?->info('Dummy stok & '.count($scenarios).' transfer dibuat.');
    }

    /**
     * Geser timestamp transfer + kartu stok terkait agar tersebar di beberapa hari terakhir.
     */
    private function backdate(Transfer $t, int $hariLalu): void
    {
        $dibuat = now()->subDays($hariLalu)->setTime(9, 0);

        $upd = ['created_at' => $dibuat, 'updated_at' => $dibuat];
        if ($t->waktu_dikirim) {
            $upd['waktu_dikirim'] = $dibuat->copy()->addHours(2);
            $upd['updated_at'] = $upd['waktu_dikirim'];
        }
        if ($t->waktu_diterima) {
            $upd['waktu_diterima'] = $dibuat->copy()->addDays(min(2, $hariLalu))->setTime(14, 0);
            $upd['updated_at'] = $upd['waktu_diterima'];
        }

        DB::table('transfers')->where('id', $t->id)->update($upd);
        DB::table('transfer_items')->where('transfer_id', $t->id)->update(['created_at' => $dibuat, 'updated_at' => $upd['updated_at']]);

        // Kartu stok: keluar/ batal ikut tanggal kirim, masuk penerimaan ikut tanggal terima.
        $kartu = DB::table('kartu_stok')->where('referensi_tipe', 'transfer')->where('referensi_id', $t->id)->get();
        foreach ($kartu as $row) {
            $isPenerimaan = str_starts_with((string) $row->catatan, 'Penerimaan');
            $tanggal = $isPenerimaan && isset($upd['waktu_diterima']) ? $upd['waktu_diterima'] : ($upd['waktu_dikirim'] ?? $dibuat);
            DB::table('kartu_stok')->where('id', $row->id)->update(['tanggal' => $tanggal]);
        }
    }
}
