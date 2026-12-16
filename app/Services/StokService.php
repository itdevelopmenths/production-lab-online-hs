<?php

namespace App\Services;

use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\Stok;
use App\Services\Stok\LapisanBiayaService;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\LokasiService;
use App\Services\Stok\LapisanKonteks;
use App\Support\KunciKlasifikasiRak;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Mesin kartu stok (append-only ledger) + saldo Stok per produk+gudang.
 * Semua pergerakan stok fisik harus lewat service ini agar saldo & kartu stok konsisten.
 */
class StokService
{
    public function __construct(
        private readonly LapisanBiayaService $lapisanBiaya,
        private readonly LokasiService $lokasiRak,
    ) {}

    /**
     * Catat mutasi masuk (in). Menambah saldo gudang + append kartu stok.
     */
    public function masuk(int $produkId, int $gudangId, float $qty, string $referensiTipe, string|int|null $referensiId = null, ?string $catatan = null, ?Carbon $tanggal = null, ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null, bool $isFree = false, ?float $hppSatuan = null): KartuStok
    {
        return $this->post('in', $produkId, $gudangId, $qty, $referensiTipe, $referensiId, $catatan, $tanggal, lapisan: $lapisan, lokasi: $lokasi, isFree: $isFree, hppSatuan: $hppSatuan);
    }

    /**
     * Catat mutasi keluar (out). Mengurangi saldo gudang + append kartu stok.
     */
    public function keluar(int $produkId, int $gudangId, float $qty, string $referensiTipe, string|int|null $referensiId = null, ?string $catatan = null, ?Carbon $tanggal = null, ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null): KartuStok
    {
        return $this->post('out', $produkId, $gudangId, $qty, $referensiTipe, $referensiId, $catatan, $tanggal, lapisan: $lapisan, lokasi: $lokasi);
    }

    /**
     * Pindah stok antar gudang (keluar dari asal, masuk ke tujuan) dalam satu transaksi.
     *
     * @return array{keluar: KartuStok, masuk: KartuStok}
     */
    public function pindah(int $produkId, int $gudangAsalId, int $gudangTujuanId, float $qtyKeluar, float $qtyMasuk, string $referensiTipe, string|int|null $referensiId = null, ?string $catatan = null, ?Carbon $tanggal = null): array
    {
        return DB::transaction(function () use ($produkId, $gudangAsalId, $gudangTujuanId, $qtyKeluar, $qtyMasuk, $referensiTipe, $referensiId, $catatan, $tanggal) {
            $out = $this->post('out', $produkId, $gudangAsalId, $qtyKeluar, $referensiTipe, $referensiId, $catatan, $tanggal);
            $in = $this->post('in', $produkId, $gudangTujuanId, $qtyMasuk, $referensiTipe, $referensiId, $catatan, $tanggal);

            return ['keluar' => $out, 'masuk' => $in];
        });
    }

    /**
     * Penyesuaian ke qty absolut (opname / mutasi manual). Selisih dicatat sebagai in/out.
     */
    public function setAbsolut(int $produkId, int $gudangId, float $qtyBaru, ?string $catatan = null): ?KartuStok
    {
        return DB::transaction(function () use ($produkId, $gudangId, $qtyBaru, $catatan) {
            $saldo = $this->saldo($produkId, $gudangId);
            $delta = $qtyBaru - $saldo;
            if (abs($delta) < 0.00001) {
                return null;
            }
            $tipe = $delta > 0 ? 'in' : 'out';

            return $this->post($tipe, $produkId, $gudangId, abs($delta), 'mutasi_manual', null, $catatan);
        });
    }

    public function saldo(int $produkId, int $gudangId): float
    {
        $stok = Stok::where('produk_id', $produkId)->where('gudang_id', $gudangId)->first();

        return $stok ? (float) $stok->qty_saat_ini : 0.0;
    }

    private function post(string $tipe, int $produkId, int $gudangId, float $qty, string $referensiTipe, string|int|null $referensiId = null, ?string $catatan = null, ?Carbon $tanggal = null, ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null, bool $isFree = false, ?float $hppSatuan = null): KartuStok
    {
        if ($qty <= 0) {
            throw new RuntimeException('Qty mutasi stok harus lebih dari 0.');
        }

        return DB::transaction(function () use ($tipe, $produkId, $gudangId, $qty, $referensiTipe, $referensiId, $catatan, $tanggal, $lapisan, $lokasi, $isFree, $hppSatuan) {
            KunciKlasifikasiRak::pakai();

            $row = DB::table('stok')->lockForUpdate()
                ->where('produk_id', $produkId)->where('gudang_id', $gudangId)->first();
            $saldo = $row ? (float) $row->qty_saat_ini : 0.0;

            if ($referensiTipe === 'stok_awal' && KartuStok::where('produk_id', $produkId)->where('gudang_id', $gudangId)->where('referensi_tipe', 'stok_awal')->exists()) {
                throw new RuntimeException('Stok Awal untuk barang ini di gudang ini sudah pernah dicatat.');
            }

            // Produk jadi: bulatkan 2 desimal seperti kolom stok/kartu_stok (PostgreSQL membulatkan saat tulis,
            // SQLite tidak), agar lapisan FIFO bergerak persis sebesar yang tersimpan di ledger.
            $isProdukJadi = DB::table('produk')->where('id', $produkId)->value('tipe') === 'produk_jadi';
            // Barang rak ikut 2 desimal agar lot sama persis dengan saldo gudang.
            $barangRak = $this->lokasiRak->berlaku($produkId, $gudangId);
            $duaDesimal = $isProdukJadi || $barangRak;
            if ($duaDesimal) {
                $qty = round($qty, 2);
            }

            $delta = $tipe === 'in' ? $qty : -$qty;
            $saldoBaru = $duaDesimal ? round($saldo + $delta, 2) : $saldo + $delta;

            if ($tipe === 'out' && $saldoBaru < 0) {
                $gudang = Gudang::find($gudangId);
                if (! $gudang || ! $gudang->allow_negative_stock) {
                    throw new RuntimeException("Stok tidak cukup untuk dikeluarkan (saldo {$saldo}, diminta {$qty}).");
                }
            }

            DB::table('stok')->updateOrInsert(
                ['produk_id' => $produkId, 'gudang_id' => $gudangId],
                ['qty_saat_ini' => $saldoBaru, 'updated_at' => now()],
            );

            $kartu = KartuStok::create([
                'tanggal' => $tanggal ?? now(),
                'produk_id' => $produkId,
                'gudang_id' => $gudangId,
                'tipe' => $tipe,
                'is_free' => $isFree,
                'qty' => $qty,
                'hpp_satuan' => $hppSatuan,
                'saldo_setelah' => $saldoBaru,
                'referensi_tipe' => $referensiTipe,
                'referensi_id' => $referensiId,
                'catatan' => $catatan,
                'created_by' => auth()->id(),
            ]);

            // Lapisan biaya FIFO hanya untuk produk jadi, di transaksi & kunci `stok` yang sama.
            // Qty yang dibulatkan menjadi 0 tidak menyentuh lapisan.
            if ($isProdukJadi && $qty > 0) {
                if ($tipe === 'in') {
                    $this->lapisanBiaya->catatMasuk($kartu, $saldo, $lapisan);
                } else {
                    $this->lapisanBiaya->catatKeluar($kartu, $lapisan);
                }
            }

            if ($barangRak && $qty > 0) {
                $this->lokasiRak->catat($kartu, $lokasi);
            }

            return $kartu;
        });
    }

    /**
     * Average HPP global per produk, satu nilai untuk semua gudang:
     *
     *   HPP Average = Σ (hpp_per_satuan × qty_dibayar) ÷ Σ qty_dibayar
     *
     * Sumbernya PO yang barangnya benar-benar diterima, ditambah Stok Awal dan Mutasi Masuk yang diisi harga
     * (kartu_stok.hpp_satuan, hanya bahan dan kemas; mutasi tanpa harga dan barang free tidak dibobot).
     *
     * - Bobot = qty_diterima dari dokumen barang datang berstatus `diposting` (bukan qty pesanan),
     *   sehingga barang yang kurang kirim tidak menurunkan HPP.
     * - PO berstatus `selesai` tanpa dokumen penerimaan (data lama) memakai qty pesanan.
     * - PO dibatalkan tidak dihitung.
     * - Barang free tidak ikut dibobot, sehingga tidak menurunkan HPP (lihat penerimaanPoPerProduk).
     * - Baris berharga yang HPP-nya belum terhitung (data lama) juga tidak dibobot.
     *
     * @param  array<int>  $produkIds  Jika kosong, hitung untuk seluruh produk yang punya harga
     * @return array<int, float> [produk_id => hpp_average]
     */
    public function averagePoHppMap(array $produkIds = []): array
    {
        $nilai = [];
        $qty = [];
        foreach ($this->penerimaanPoPerProduk($produkIds) as $row) {
            $id = (int) $row->produk_id;
            $nilai[$id] = (float) $row->total_nilai;
            $qty[$id] = (float) $row->qty_berharga;
        }

        // Harga manual produk jadi hanya untuk lapisan FIFO; HPP layar stok dan master tidak ikut berubah.
        $mutasi = DB::table('kartu_stok as k')
            ->join('produk as p', 'p.id', '=', 'k.produk_id')
            ->whereIn('p.tipe', ['bahan', 'kemas'])
            ->where('k.tipe', 'in')
            ->whereIn('k.referensi_tipe', ['mutasi_manual', 'stok_awal'])
            ->where('k.hpp_satuan', '>', 0)
            ->where('k.is_free', false)
            ->when(! empty($produkIds), fn ($q) => $q->whereIn('k.produk_id', $produkIds))
            ->groupBy('k.produk_id')
            ->select('k.produk_id')
            ->selectRaw('SUM(k.hpp_satuan * k.qty) as total_nilai')
            ->selectRaw('SUM(k.qty) as total_qty')
            ->get();

        foreach ($mutasi as $row) {
            $id = (int) $row->produk_id;
            $nilai[$id] = ($nilai[$id] ?? 0) + (float) $row->total_nilai;
            $qty[$id] = ($qty[$id] ?? 0) + (float) $row->total_qty;
        }

        $result = [];
        foreach ($qty as $id => $jumlah) {
            if ($jumlah > 0) {
                $avg = round($nilai[$id] / $jumlah, 4);
                if ($avg > 0) {
                    $result[$id] = $avg;
                }
            }
        }

        return $result;
    }

    /**
     * Porsi stok yang dibayar per produk (0..1), pengali Nilai Stok:
     *
     *   porsi_bayar = masuk_bayar ÷ (masuk_bayar + masuk_free)
     *
     * Dari seluruh riwayat: penerimaan PO, Stok Awal, Mutasi Manual / opname masuk, dan hasil batch produk jadi.
     * Transfer, retur, dan sisa produksi bahan tidak dihitung karena hanya memindahkan barang yang sudah dimiliki.
     *
     * @param  array<int>  $produkIds  Jika kosong, hitung untuk seluruh produk
     * @return array<int, float> hanya produk yang punya barang free; produk lain berarti 1
     */
    public function porsiBayarMap(array $produkIds = []): array
    {
        $bayar = [];
        $free = [];

        foreach ($this->penerimaanPoPerProduk($produkIds) as $row) {
            $bayar[(int) $row->produk_id] = (float) $row->qty_bayar;
            $free[(int) $row->produk_id] = (float) $row->qty_free;
        }

        $ledger = DB::table('kartu_stok as k')
            ->join('produk as p', 'p.id', '=', 'k.produk_id')
            ->where('k.tipe', 'in')
            ->where(function ($q) {
                $q->whereIn('k.referensi_tipe', ['mutasi_manual', 'stok_awal'])
                    ->orWhere(fn ($batch) => $batch->where('k.referensi_tipe', 'batch_produksi')->where('p.tipe', 'produk_jadi'));
            })
            ->when(! empty($produkIds), fn ($q) => $q->whereIn('k.produk_id', $produkIds))
            ->groupBy('k.produk_id')
            ->select('k.produk_id')
            ->selectRaw('SUM(CASE WHEN k.is_free THEN 0 ELSE k.qty END) as qty_bayar')
            ->selectRaw('SUM(CASE WHEN k.is_free THEN k.qty ELSE 0 END) as qty_free')
            ->get();

        foreach ($ledger as $row) {
            $id = (int) $row->produk_id;
            $bayar[$id] = ($bayar[$id] ?? 0) + (float) $row->qty_bayar;
            $free[$id] = ($free[$id] ?? 0) + (float) $row->qty_free;
        }

        $result = [];
        foreach ($free as $id => $qtyFree) {
            if ($qtyFree > 0) {
                $result[$id] = $bayar[$id] / ($bayar[$id] + $qtyFree);
            }
        }

        return $result;
    }

    /**
     * Qty diterima dari PO per produk, dipecah dibayar dan free. Free = rincian "free" pada penerimaan,
     * atau seluruh qty baris PO berharga Rp0 (lihat PurchaseOrderItem::isFree).
     * `qty_berharga` = qty dibayar yang HPP-nya diketahui, pembagi HPP rata-rata.
     *
     * @param  array<int>  $produkIds
     * @return Collection<int, object{produk_id: int, total_nilai: float, qty_bayar: float, qty_berharga: float, qty_free: float}>
     */
    private function penerimaanPoPerProduk(array $produkIds): Collection
    {
        $dokumenDiterima = fn () => DB::table('barang_datang_items as bdi')
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as rpo', 'rpo.id', '=', 'bd.po_id')
            ->where(function ($q) {
                $q->where('bd.status_posting', 'diposting')
                    ->orWhere('rpo.status', 'selesai');
            })
            ->groupBy('bdi.po_item_id');

        $received = $dokumenDiterima()->select('bdi.po_item_id', DB::raw('SUM(bdi.qty_diterima) as qty_terima'));

        $rincianFree = $dokumenDiterima()
            ->join('barang_datang_rincian as r', 'r.bardat_item_id', '=', 'bdi.id')
            ->where('r.jenis', 'free')
            ->select('bdi.po_item_id', DB::raw('SUM(r.qty) as qty_free'));

        $qtyEfektif = "CASE WHEN rcv.po_item_id IS NOT NULL THEN rcv.qty_terima WHEN po.status = 'selesai' THEN poi.qty ELSE 0 END";
        // Tanpa LEAST/GREATEST agar jalan di PostgreSQL dan SQLite.
        $qtyFree = "CASE WHEN poi.hpp_per_satuan <= 0 AND poi.harga_total - poi.diskon <= 0 THEN ({$qtyEfektif})
                         WHEN fr.qty_free IS NULL THEN 0
                         WHEN fr.qty_free > ({$qtyEfektif}) THEN ({$qtyEfektif})
                         ELSE fr.qty_free END";

        return DB::table('purchase_order_items as poi')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.po_id')
            ->leftJoinSub($received, 'rcv', 'rcv.po_item_id', '=', 'poi.id')
            ->leftJoinSub($rincianFree, 'fr', 'fr.po_item_id', '=', 'poi.id')
            ->where('po.status', '!=', 'dibatalkan')
            ->whereRaw("({$qtyEfektif}) > 0")
            ->when(! empty($produkIds), fn ($q) => $q->whereIn('poi.produk_id', $produkIds))
            ->groupBy('poi.produk_id')
            ->select(
                'poi.produk_id',
                DB::raw("SUM(poi.hpp_per_satuan * (({$qtyEfektif}) - ({$qtyFree}))) as total_nilai"),
                DB::raw("SUM(({$qtyEfektif}) - ({$qtyFree})) as qty_bayar"),
                DB::raw("SUM(CASE WHEN poi.hpp_per_satuan > 0 THEN ({$qtyEfektif}) - ({$qtyFree}) ELSE 0 END) as qty_berharga"),
                DB::raw("SUM({$qtyFree}) as qty_free")
            )
            ->get();
    }

    /**
     * Simpan average HPP terbaru ke master produk (produk.harga_hpp),
     * dipanggil setelah penerimaan PO agar master selalu sama dengan HPP sistem.
     * Lewat model Produk supaya perubahan masuk jejak audit master data.
     *
     * @param  array<int>  $produkIds
     */
    public function syncHargaHppAverage(array $produkIds): void
    {
        $produkIds = array_values(array_unique(array_filter(array_map('intval', $produkIds))));
        if (empty($produkIds)) {
            return;
        }

        $averages = $this->averagePoHppMap($produkIds);
        if (empty($averages)) {
            return;
        }

        foreach (Produk::whereIn('id', array_keys($averages))->get() as $produk) {
            $avg = $averages[(int) $produk->id];
            if (abs((float) $produk->harga_hpp - $avg) < 0.00005) {
                continue;
            }

            $produk->harga_hpp = $avg;
            $produk->save();
        }
    }

    /**
     * Hitung nilai HPP untuk daftar produk atau seluruh produk,
     * dengan hierarki resolusi identik 100% dengan kolom HPP di Stok & Mutasi (resources/views/stok/index.blade.php):
     * 1. Prioritas 1: Average HPP global dari seluruh PO yang sudah diterima gudang (lihat averagePoHppMap)
     * 2. Prioritas 2 (Fallback 1): Master Produk (harga_hpp)
     * 3. Prioritas 3 (Fallback 2): Referensi Analisa Lokal (analisa_lokal_input.harga_per_satuan)
     * 4. Prioritas 4 (Fallback 3): Referensi Analisa Impor (analisa_impor_meta.harga_per_satuan)
     * 5. Khusus produk jadi: Kalkulasi akumulasi HPP bahan dari resep BOM (jika ada)
     *
     * @param  array<int>  $produkIds  Jika kosong, hitung untuk seluruh produk aktif
     * @return array<int, float> [produk_id => hpp_value]
     */
    public function resolveHppMap(array $produkIds = []): array
    {
        // 0. Resep BOM (untuk produk jadi). Bahan BOM ikut di-lookup agar HPP-nya ter-resolve.
        $bomQuery = DB::table('bom')->select('produk_jadi_id', 'bahan_id', 'qty_per_unit');
        if (! empty($produkIds)) {
            $bomQuery->whereIn('produk_jadi_id', $produkIds);
        }
        $bomLines = $bomQuery->get();

        $lookupIds = empty($produkIds)
            ? []
            : array_values(array_unique(array_merge($produkIds, $bomLines->pluck('bahan_id')->all())));

        // 1. Average HPP global dari seluruh PO yang sudah diterima gudang (sama untuk semua gudang)
        $avgPoHpp = $this->averagePoHppMap($lookupIds);

        // 2. Referensi harga dari analisa stok sebagai fallback
        $analisaLokalQuery = DB::table('analisa_lokal_input')->where('harga_per_satuan', '>', 0);
        if (! empty($lookupIds)) {
            $analisaLokalQuery->whereIn('produk_id', $lookupIds);
        }
        $analisaLokalPrices = $analisaLokalQuery->pluck('harga_per_satuan', 'produk_id');

        $analisaImporQuery = DB::table('analisa_impor_meta')->where('harga_per_satuan', '>', 0);
        if (! empty($lookupIds)) {
            $analisaImporQuery->whereIn('produk_id', $lookupIds);
        }
        $analisaImporPrices = $analisaImporQuery->pluck('harga_per_satuan', 'produk_id');

        // 3. Master Produk (harga_hpp & tipe)
        $masterQuery = DB::table('produk')->select('id', 'tipe', 'harga_hpp');
        if (! empty($lookupIds)) {
            $masterQuery->whereIn('id', $lookupIds);
        }
        $masterProducts = $masterQuery->get()->keyBy('id');

        $resolveRawMaterialHpp = function ($pId, $fallbackHarga = 0) use ($avgPoHpp, $masterProducts, $analisaLokalPrices, $analisaImporPrices) {
            if (isset($avgPoHpp[$pId]) && (float) $avgPoHpp[$pId] > 0) {
                return (float) $avgPoHpp[$pId];
            }
            $masterHpp = (float) ($masterProducts[$pId]->harga_hpp ?? $fallbackHarga);
            if ($masterHpp > 0) {
                return $masterHpp;
            }
            if (isset($analisaLokalPrices[$pId]) && (float) $analisaLokalPrices[$pId] > 0) {
                return (float) $analisaLokalPrices[$pId];
            }
            if (isset($analisaImporPrices[$pId]) && (float) $analisaImporPrices[$pId] > 0) {
                return (float) $analisaImporPrices[$pId];
            }

            return 0.0;
        };

        // 4. Hitung BOM jika ada produk jadi
        $bomHppMap = [];
        foreach ($bomLines as $line) {
            $ingHpp = $resolveRawMaterialHpp($line->bahan_id);
            $bomHppMap[$line->produk_jadi_id] = ($bomHppMap[$line->produk_jadi_id] ?? 0.0) + ((float) $line->qty_per_unit * $ingHpp);
        }

        $result = [];
        $targetIds = ! empty($produkIds) ? $produkIds : $masterProducts->keys()->all();

        foreach ($targetIds as $id) {
            $prod = $masterProducts[$id] ?? null;
            if (! $prod) {
                $result[$id] = 0.0;

                continue;
            }

            if (in_array($prod->tipe, ['bahan', 'kemas'], true)) {
                $result[$id] = $resolveRawMaterialHpp($id, (float) $prod->harga_hpp);
            } else {
                $bomVal = (float) ($bomHppMap[$id] ?? 0);
                $result[$id] = $bomVal > 0 ? $bomVal : $resolveRawMaterialHpp($id, (float) $prod->harga_hpp);
            }
        }

        return $result;
    }
}
