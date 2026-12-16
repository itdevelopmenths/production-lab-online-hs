<?php

namespace App\Services\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\MutasiLokasi;
use App\Models\PickingList;
use App\Models\Produk;
use App\Models\Stok;
use App\Models\StokLokasi;
use App\Services\StokService;
use App\Support\KunciKlasifikasiRak;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saldo awal dari sheet STOK FIFO, lalu aktivasi gudang berlokasi.
 * Biasanya hanya membagi stok yang sudah ada ke lokasi. Mode lengkap juga membuat
 * barang yang belum ada dan menyamakan stok gudang dengan isi file.
 */
class SaldoAwalLokasiService
{
    private const KOLOM = ['kode barang', 'tanggal fifo', 'lokasi', 'sisa stok fifo'];

    /** Penanda di kartu stok bahwa stok terakhir diisi oleh saldo awal. */
    private const CATATAN_STOK = 'Saldo awal lokasi rak';

    /**
     * Tidak memakai FOR UPDATE: itu bentrok dengan foreign key kartu_stok milik pergerakan stok yang sedang
     * memegang baris `stok`, lalu keduanya saling menunggu. Kunci bersama (Picking List) tetap tertahan.
     */
    private const KUNCI_GUDANG = 'for no key update';

    private const ERROR_RUMUS = '~^#(N/A|REF!|VALUE!|NAME\?|DIV/0!|NUM!|NULL!|ERROR!|SPILL!|CALC!)~i';

    private const BULAN = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    public function __construct(private LokasiService $lokasiRak, private StokService $stok) {}

    /** Titik = pemisah ribuan, koma = desimal (maksimal 2). `1.5` tidak sah, bukan 15. */
    public static function parseQty(string $teks): ?float
    {
        $teks = trim($teks);

        if (! preg_match('/^-?(\d+|[1-9]\d{0,2}(\.\d{3})+)(,\d{1,2})?$/', $teks)) {
            return null;
        }

        return (float) str_replace(['.', ','], ['', '.'], $teks);
    }

    /** `12 November 2026` atau `12/11/2026` (hari/bulan/tahun). */
    public static function parseTanggal(string $teks): ?string
    {
        $teks = mb_strtolower(trim($teks));

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $teks, $m)) {
            [, $hari, $bulan, $tahun] = $m;
        } elseif (preg_match('/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/', $teks, $m)) {
            [, $hari, $nama, $tahun] = $m;
            $bulan = self::BULAN[$nama] ?? 0;
        } else {
            return null;
        }

        return checkdate((int) $bulan, (int) $hari, (int) $tahun)
            ? sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari)
            : null;
    }

    /**
     * Mengganti seluruh saldo awal gudang.
     *
     * @param  ?string  $tanggalPengganti  `Y-m-d` untuk sel tanggal FIFO yang kosong.
     * @param  bool  $lengkap  Buat barang yang belum ada dan isi stok gudang dari file.
     * @param  ?int  $kategoriId  Kategori barang baru (mode lengkap).
     * @return array{lot: int, total: float, lot_tanggal_pengganti: int, barang_baru: array<int, string>, dinolkan: array<int, string>}
     */
    public function muat(int $gudangId, string $path, ?string $tanggalPengganti = null, bool $lengkap = false, ?int $kategoriId = null): array
    {
        $this->pastikanBelumAktif($gudangId);

        ['lots' => $lots, 'pengganti' => $pengganti, 'baru' => $barangBaru] = $this->bacaFile($gudangId, $path, $tanggalPengganti, $lengkap);

        if ($barangBaru !== [] && ! Kategori::whereKey($kategoriId)->where('dicatat_di_rak', true)->exists()) {
            throw ValidationException::withMessages(['file' => 'Pilih kategori barang baru yang "Dicatat di rak".']);
        }

        return DB::transaction(function () use ($gudangId, $lots, $pengganti, $barangBaru, $lengkap, $kategoriId) {
            // Diambil sebelum kunci gudang karena muat lengkap juga menggerakkan stok.
            KunciKlasifikasiRak::pakai();
            // Dikunci dan diperiksa ulang: gudang bisa diaktifkan selagi file dibaca.
            Gudang::lock(self::KUNCI_GUDANG)->findOrFail($gudangId);
            $this->pastikanBelumAktif($gudangId);

            $dimuatSebelumnya = StokLokasi::where('gudang_id', $gudangId)->where('sumber_tipe', 'saldo_awal')
                ->distinct()->orderBy('produk_id')->pluck('produk_id');

            // Baris Picking List lama tetap ada: stok_lokasi_id-nya nullOnDelete.
            StokLokasi::where('gudang_id', $gudangId)->delete();

            $idBaru = [];
            $dibuat = [];

            foreach ($barangBaru as $kunci => $barang) {
                // firstOrCreate: kiriman ganda bisa membaca file sebelum barang pertama tersimpan.
                $produk = Produk::firstOrCreate(['sku' => $barang['sku']], [
                    'kategori_id' => $kategoriId,
                    'nama' => $barang['nama'],
                    'nama_produk' => $barang['nama'],
                    'tipe' => 'kemas',
                    'satuan' => 'pcs',
                    'is_active' => true,
                ]);
                $idBaru[$kunci] = $produk->id;

                if ($produk->wasRecentlyCreated) {
                    $dibuat[] = $produk->sku;
                }
            }

            $jumlah = [];

            foreach ($lots as $lot) {
                $lot['produk_id'] ??= $idBaru[$lot['baru']];
                unset($lot['baru']);
                StokLokasi::create($lot + ['gudang_id' => $gudangId, 'sumber_tipe' => 'saldo_awal', 'sumber_id' => '']);
                $jumlah[$lot['produk_id']] = round(($jumlah[$lot['produk_id']] ?? 0) + $lot['qty_sisa'], 2);
            }

            $dinolkan = [];

            if ($lengkap) {
                // Urutan id tetap agar kunci baris stok tidak saling menunggu.
                ksort($jumlah);

                foreach ($jumlah as $produkId => $qty) {
                    $this->stok->setAbsolut($produkId, $gudangId, $qty, self::CATATAN_STOK);
                }

                $dinolkan = $this->nolkan($gudangId, $dimuatSebelumnya->diff(array_keys($jumlah)));
            }

            return [
                'lot' => count($lots),
                'total' => round(array_sum(array_column($lots, 'qty_sisa')), 2),
                'lot_tanggal_pengganti' => $pengganti,
                'barang_baru' => $dibuat,
                'dinolkan' => $dinolkan,
            ];
        });
    }

    /**
     * Barang rak (atau barang yang punya lot) yang stok sistemnya beda dengan jumlah per lokasi.
     *
     * @return Collection<int, array{produk_id: int, sku: string, nama: string, dicatat_di_rak: bool, stok_sistem: float, saldo_rak: float, selisih: float}>
     */
    public function selisih(int $gudangId): Collection
    {
        $sistem = DB::table('stok')->where('gudang_id', $gudangId)->pluck('qty_saat_ini', 'produk_id');
        // Lot habis tidak dihapus; tanpa saringan ini barang yang sudah keluar dari aturan rak dilaporkan selisih.
        $rak = DB::table('stok_lokasi')->where('gudang_id', $gudangId)->where('qty_sisa', '>', 0)
            ->groupBy('produk_id')
            ->selectRaw('produk_id, sum(qty_sisa) as jumlah')
            ->pluck('jumlah', 'produk_id');

        return DB::table('produk')
            ->join('kategori', 'kategori.id', '=', 'produk.kategori_id')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('kategori.dicatat_di_rak', true)->whereIn('produk.id', $sistem->keys()))
                ->orWhereIn('produk.id', $rak->keys()))
            ->orderBy('produk.sku')
            ->get(['produk.id', 'produk.sku', 'produk.nama', 'kategori.dicatat_di_rak'])
            ->map(function ($p) use ($sistem, $rak) {
                $stokSistem = (float) ($sistem[$p->id] ?? 0);
                $saldoRak = (float) ($rak[$p->id] ?? 0);

                return [
                    'produk_id' => (int) $p->id,
                    'sku' => $p->sku,
                    'nama' => $p->nama,
                    'dicatat_di_rak' => (bool) $p->dicatat_di_rak,
                    'stok_sistem' => $stokSistem,
                    'saldo_rak' => $saldoRak,
                    'selisih' => round($stokSistem - $saldoRak, 2),
                ];
            })
            ->filter(fn (array $baris) => abs($baris['selisih']) >= 0.005)
            ->values();
    }

    /**
     * Apa yang akan dilakukan Aktifkan terhadap lot, per barang. `minus` menggagalkan aktivasi.
     *
     * @return array{masuk: Collection, dikurangi: Collection, minus: Collection}
     */
    public function rencanaAktivasi(int $gudangId, ?Collection $selisih = null): array
    {
        $rak = ($selisih ?? $this->selisih($gudangId))->where('dicatat_di_rak', true);
        [$minus, $sisanya] = $rak->partition(fn (array $baris) => $baris['stok_sistem'] < 0);

        // Barang bukan rak dibaca dari lot, bukan dari selisih: lotnya tetap harus dibuang walau jumlahnya cocok.
        $bukanRak = DB::table('stok_lokasi')
            ->join('produk', 'produk.id', '=', 'stok_lokasi.produk_id')
            ->join('kategori', 'kategori.id', '=', 'produk.kategori_id')
            ->where('stok_lokasi.gudang_id', $gudangId)
            ->where('stok_lokasi.qty_sisa', '>', 0)
            ->where('kategori.dicatat_di_rak', false)
            ->distinct()
            ->get(['produk.id as produk_id', 'produk.sku'])
            ->map(fn ($p) => ['produk_id' => (int) $p->produk_id, 'sku' => $p->sku, 'dicatat_di_rak' => false]);

        return [
            'masuk' => $sisanya->where('selisih', '>', 0)->values(),
            'dikurangi' => $sisanya->where('selisih', '<', 0)->values()->concat($bukanRak),
            'minus' => $minus->values(),
        ];
    }

    /**
     * Barang yang baru menjadi barang rak: stoknya di gudang rak aktif langsung masuk RCV bertanggal hari ini.
     *
     * @param  array<int, int>  $produkIds
     * @return string Kalimat tambahan untuk pesan sukses; kosong bila tidak ada yang dipindahkan.
     */
    public function masukkanOtomatisKeRcv(array $produkIds): string
    {
        return DB::transaction(function () use ($produkIds) {
            KunciKlasifikasiRak::ubah();

            $masuk = [];
            $nama = [];

            // Kunci bersama, urut id: menahan Aktifkan/Nonaktifkan tanpa bentrok dengan foreign key
            // kartu_stok milik pergerakan stok yang sedang memegang baris `stok`.
            foreach (Gudang::where('pakai_lokasi_rak', true)->orderBy('id')->sharedLock()->get(['id', 'nama']) as $gudang) {
                Stok::where('gudang_id', $gudang->id)->whereIn('produk_id', $produkIds)->lockForUpdate()->get(['produk_id']);

                $lebih = $this->selisih($gudang->id)->where('dicatat_di_rak', true)->where('selisih', '>', 0)->whereIn('produk_id', $produkIds);

                if ($lebih->isEmpty()) {
                    continue;
                }

                $this->tambahKeRcv($gudang->id, $lebih, now()->toDateString(), true);
                $masuk += $lebih->pluck('produk_id', 'produk_id')->all();
                $nama[] = $gudang->nama;
            }

            sort($nama);

            return $masuk === [] ? '' : ' '.count($masuk).' barang masuk RCV di '.implode(', ', $nama).'.';
        });
    }

    /** Dipakai layar untuk meminta konfirmasi sebelum barang berstok dijadikan barang rak. */
    public function stokDiGudangRak(array $produkIds): bool
    {
        return Stok::whereIn('produk_id', $produkIds)->where('qty_saat_ini', '>', 0)
            ->whereIn('gudang_id', Gudang::where('pakai_lokasi_rak', true)->select('id'))
            ->exists();
    }

    /**
     * Cadangan untuk gudang aktif: stok sistem yang belum punya lokasi dijadikan lot di Area Penerimaan.
     * Stok gudang tidak berubah. Selisih minus dibiarkan; desimal ikut masuk karena Stock Opname menolak barang rak.
     *
     * @return array{lot: int, total: float}
     */
    public function isiSelisihKeRcv(int $gudangId, string $tanggalFifo): array
    {
        return DB::transaction(function () use ($gudangId, $tanggalFifo) {
            if (! Gudang::lock(self::KUNCI_GUDANG)->findOrFail($gudangId)->pakai_lokasi_rak) {
                throw ValidationException::withMessages(['selisih' => 'Lokasi rak belum aktif. Tekan Aktifkan; selisih masuk RCV otomatis.']);
            }

            // Kunci stok agar tidak berubah antara hitung selisih dan simpan lot.
            Stok::where('gudang_id', $gudangId)->lockForUpdate()->get(['produk_id']);

            $lebih = $this->selisih($gudangId)->where('dicatat_di_rak', true)->where('selisih', '>', 0);

            if ($lebih->isEmpty()) {
                throw ValidationException::withMessages(['selisih' => 'Tidak ada selisih lebih yang bisa dimasukkan ke RCV.']);
            }

            $this->tambahKeRcv($gudangId, $lebih, $tanggalFifo, true);

            return ['lot' => $lebih->count(), 'total' => round($lebih->sum('selisih'), 2)];
        });
    }

    public function aktifkan(int $gudangId, ?string $tanggalFifo = null): array
    {
        if (! config('lokasi.aktivasi_dibuka')) {
            throw new LokasiException('Aktivasi lokasi rak sedang dikunci.');
        }

        return DB::transaction(function () use ($gudangId, $tanggalFifo) {
            KunciKlasifikasiRak::ubah();
            $gudang = Gudang::lock(self::KUNCI_GUDANG)->findOrFail($gudangId);

            if ($gudang->pakai_lokasi_rak) {
                throw new LokasiException('Lokasi rak gudang ini sudah aktif.');
            }
            if ($gudang->allow_negative_stock) {
                throw new LokasiException('Matikan dulu "Izinkan Saldo Stok Negatif" pada gudang ini.');
            }

            // Kunci stok agar tidak berubah antara penyamaan lot dan aktivasi.
            Stok::where('gudang_id', $gudangId)->lockForUpdate()->get(['produk_id']);

            $rencana = $this->rencanaAktivasi($gudangId);

            if ($rencana['minus']->isNotEmpty()) {
                throw new LokasiException('Stok sistem minus: '.$rencana['minus']->take(20)->pluck('sku')->implode(', ').'. Bereskan lewat Stock Opname.');
            }

            [$rak, $bukanRak] = $rencana['dikurangi']->partition(fn (array $baris) => $baris['dicatat_di_rak']);
            StokLokasi::where('gudang_id', $gudangId)->whereIn('produk_id', $bukanRak->pluck('produk_id'))->delete();

            foreach ($rak as $baris) {
                $this->kurangiLot($gudangId, $baris['produk_id'], -$baris['selisih']);
            }

            $this->tambahKeRcv($gudangId, $rencana['masuk'], $tanggalFifo ?? now()->toDateString(), false);

            $this->lokasiRak->areaPenerimaan($gudangId);
            $gudang->update(['pakai_lokasi_rak' => true]);
            $this->catatSemuaLot($gudangId, 'masuk', 'saldo_awal');

            return ['masuk' => $rencana['masuk']->count(), 'dikurangi' => $rencana['dikurangi']->count()];
        });
    }

    /** Lot melebihi stok sistem (barang keluar sebelum aktif): yang tertua dikurangi lebih dulu. */
    private function kurangiLot(int $gudangId, int $produkId, float $qty): void
    {
        $lots = StokLokasi::where('gudang_id', $gudangId)->where('produk_id', $produkId)->where('qty_sisa', '>', 0)
            ->orderBy('tanggal_fifo')
            ->orderBy(LokasiRak::select('kode')->whereColumn('lokasi_rak.id', 'stok_lokasi.lokasi_id'))
            ->orderBy('created_at')->orderBy('id')
            ->lockForUpdate()->get();

        foreach ($lots as $lot) {
            if ($qty <= 0) {
                break;
            }

            $ambil = min($qty, (float) $lot->qty_sisa);
            $qty = round($qty - $ambil, 2);
            $sisa = round($lot->qty_sisa - $ambil, 2);
            $sisa > 0 ? $lot->update(['qty_sisa' => $sisa]) : $lot->delete();
        }
    }

    /** Selisih lebih menjadi lot di Area Penerimaan. `$catatMutasi` hanya untuk gudang yang sudah aktif. */
    private function tambahKeRcv(int $gudangId, Collection $baris, string $tanggalFifo, bool $catatMutasi): void
    {
        if ($baris->isEmpty()) {
            return;
        }

        $rcv = $this->lokasiRak->areaPenerimaan($gudangId);
        $kelompok = (string) Str::uuid();

        foreach ($baris as $satu) {
            // Lot RCV bertanggal sama bisa sudah ada dari muat CSV.
            $identitas = ['lokasi_id' => $rcv->id, 'produk_id' => $satu['produk_id'], 'sumber_tipe' => 'saldo_awal', 'sumber_id' => ''];
            $lot = StokLokasi::where($identitas)->whereDate('tanggal_fifo', $tanggalFifo)->lockForUpdate()->first()
                ?? new StokLokasi($identitas + ['gudang_id' => $gudangId, 'tanggal_fifo' => $tanggalFifo, 'qty_sisa' => 0]);

            // Lot kosong yang terisi lagi dihitung umurnya dari sekarang (sama dengan LokasiService).
            if ($lot->exists && $lot->qty_sisa <= 0) {
                $lot->created_at = now();
            }

            $lot->qty_sisa = round($lot->qty_sisa + $satu['selisih'], 2);
            $lot->save();

            if ($catatMutasi) {
                MutasiLokasi::create([
                    'waktu' => now(),
                    'tanggal' => now()->toDateString(),
                    'gudang_id' => $gudangId,
                    'produk_id' => $satu['produk_id'],
                    'jenis' => 'masuk',
                    'ke_lokasi_id' => $rcv->id,
                    'qty' => $satu['selisih'],
                    'tanggal_fifo' => $tanggalFifo,
                    'sumber_tipe' => 'saldo_awal',
                    'sumber_id' => '',
                    'referensi_tipe' => 'saldo_awal',
                    'kelompok_id' => $kelompok,
                    'created_by' => auth()->id(),
                ]);
            }
        }
    }

    /** Jalan keluar bila ada masalah. Riwayat mutasi disimpan; Aktifkan lagi memasukkan semua stok ke RCV. */
    public function nonaktifkan(int $gudangId): void
    {
        DB::transaction(function () use ($gudangId) {
            KunciKlasifikasiRak::ubah();
            $gudang = Gudang::lock(self::KUNCI_GUDANG)->findOrFail($gudangId);

            if (! $gudang->pakai_lokasi_rak) {
                throw new LokasiException('Lokasi rak gudang ini tidak aktif.');
            }

            $menahan = PickingList::aktif()->where('gudang_id', $gudangId)->orderBy('no_picking')->pluck('no_picking');

            if ($menahan->isNotEmpty()) {
                throw new LokasiException('Selesaikan atau batalkan dulu Picking List yang masih aktif: '.$menahan->take(20)->implode(', ').'.');
            }

            $this->catatSemuaLot($gudangId, 'keluar', 'nonaktifkan');
            StokLokasi::where('gudang_id', $gudangId)->delete();
            $gudang->update(['pakai_lokasi_rak' => false]);
        });
    }

    private function catatSemuaLot(int $gudangId, string $jenis, string $referensi): void
    {
        $kelompok = (string) Str::uuid();

        foreach (StokLokasi::where('gudang_id', $gudangId)->where('qty_sisa', '>', 0)->get() as $lot) {
            MutasiLokasi::create([
                'waktu' => now(),
                'tanggal' => now()->toDateString(),
                'gudang_id' => $gudangId,
                'produk_id' => $lot->produk_id,
                'jenis' => $jenis,
                'dari_lokasi_id' => $jenis === 'keluar' ? $lot->lokasi_id : null,
                'ke_lokasi_id' => $jenis === 'masuk' ? $lot->lokasi_id : null,
                'qty' => $lot->qty_sisa,
                'tanggal_fifo' => $lot->tanggal_fifo->toDateString(),
                'sumber_tipe' => $lot->sumber_tipe,
                'sumber_id' => $lot->sumber_id,
                'referensi_tipe' => $referensi,
                'kelompok_id' => $kelompok,
                'created_by' => auth()->id(),
            ]);
        }
    }

    /**
     * Nolkan stok barang yang hilang dari file, hanya bila perubahan terakhirnya berasal dari saldo awal.
     *
     * @return array<int, string> SKU yang dinolkan
     */
    private function nolkan(int $gudangId, Collection $produkIds): array
    {
        $sku = [];

        foreach ($produkIds as $produkId) {
            $terakhir = KartuStok::where('gudang_id', $gudangId)->where('produk_id', $produkId)
                ->orderByDesc('created_at')->orderByDesc('id')->value('catatan');

            if ($terakhir !== self::CATATAN_STOK) {
                continue;
            }

            if ($this->stok->setAbsolut((int) $produkId, $gudangId, 0, self::CATATAN_STOK)) {
                $sku[] = Produk::whereKey($produkId)->value('sku');
            }
        }

        sort($sku);

        return $sku;
    }

    private static function bersihkan(string $teks): string
    {
        // Modifier /u menghasilkan null untuk teks bukan UTF-8; dibiarkan agar ditolak oleh pemeriksaan.
        $bersih = preg_replace(['/[\x{200B}\x{FEFF}]/u', '/\x{00A0}/u'], ['', ' '], $teks);

        return $bersih === null ? $teks : trim($bersih);
    }

    private function pastikanBelumAktif(int $gudangId): void
    {
        if (Gudang::whereKey($gudangId)->where('pakai_lokasi_rak', true)->exists()) {
            throw ValidationException::withMessages(['file' => 'Lokasi rak sudah aktif; saldo awal tidak dapat dimuat ulang.']);
        }
    }

    /**
     * Hanya membaca dan memeriksa. Barang baru ditandai `produk_id` null dan `baru` = kodenya (huruf besar).
     *
     * @return array{lots: array<int, array{lokasi_id: int, produk_id: ?int, baru: ?string, tanggal_fifo: string, qty_sisa: float}>, pengganti: int, baru: array<string, array{sku: string, nama: string}>}
     */
    private function bacaFile(int $gudangId, string $path, ?string $tanggalPengganti, bool $lengkap): array
    {
        $baris = BacaCsv::baris($path);

        if ($baris !== [] && array_diff(self::KOLOM, array_keys(reset($baris))) !== []) {
            throw ValidationException::withMessages(['file' => 'File harus berisi kolom Kode Barang, Tanggal FIFO, Lokasi, Sisa Stok FIFO.']);
        }

        // Spasi tak terlihat dari spreadsheet tidak boleh membuat barang kembar.
        $baris = array_map(function (array $data) {
            foreach (['kode barang', 'nama barang'] as $kolom) {
                if (isset($data[$kolom])) {
                    $data[$kolom] = self::bersihkan($data[$kolom]);
                }
            }

            return $data;
        }, $baris);

        $produk = DB::table('produk')
            ->leftJoin('kategori', 'kategori.id', '=', 'produk.kategori_id')
            ->get(['produk.id', 'produk.sku', 'kategori.dicatat_di_rak'])
            ->keyBy(fn ($p) => mb_strtoupper(trim((string) $p->sku)));
        $lokasi = LokasiRak::where('gudang_id', $gudangId)->where('is_active', true)
            ->pluck('id', 'kode')
            ->mapWithKeys(fn ($id, $kode) => [mb_strtoupper($kode) => $id]);

        // Nama barang baru: sel Nama Barang terisi pertama untuk kode itu.
        $namaDiFile = [];
        foreach ($baris as $data) {
            if (($data['nama barang'] ?? '') !== '') {
                $namaDiFile[mb_strtoupper($data['kode barang'])] ??= $data['nama barang'];
            }
        }

        $lots = [];
        $barangBaru = [];
        $salah = [];
        $pengganti = [];
        $besok = Carbon::tomorrow()->toDateString();

        foreach ($baris as $nomor => $data) {
            $qty = self::parseQty($data['sisa stok fifo']);

            if ($qty === 0.0 || ($data['kode barang'] === '' && $data['sisa stok fifo'] === '')) {
                continue;
            }

            $kode = $data['kode barang'];
            $kodeBesar = mb_strtoupper($kode);
            $barang = $produk->get($kodeBesar);
            $baru = $lengkap && ! $barang;
            $nama = $namaDiFile[$kodeBesar] ?? '';
            $lokasiId = $lokasi->get(mb_strtoupper($data['lokasi']));
            $tanggalKosong = $data['tanggal fifo'] === '';
            $tanggal = $tanggalKosong ? $tanggalPengganti : self::parseTanggal($data['tanggal fifo']);

            $alasan = match (true) {
                $baru && $kode === '' => 'kode barang kosong',
                $baru && (! mb_check_encoding($kode, 'UTF-8') || ! mb_check_encoding($nama, 'UTF-8')) => 'kode atau nama barang bukan teks UTF-8 (simpan ulang sebagai CSV UTF-8)',
                $baru && preg_grep(self::ERROR_RUMUS, [$kode, $nama]) !== [] => 'kode atau nama barang berisi error rumus spreadsheet',
                $baru && mb_strlen($kode) > 30 => 'kode barang lebih dari 30 karakter',
                $baru && $nama === '' => 'nama barang kosong',
                $baru && mb_strlen($nama) > 150 => 'nama barang lebih dari 150 karakter',
                ! $baru && ! $barang => "kode barang \"{$kode}\" tidak dikenal",
                ! $baru && ! $barang->dicatat_di_rak => "barang {$kode} bukan kategori yang dicatat di rak",
                ! $lokasiId => "lokasi \"{$data['lokasi']}\" tidak dikenal atau nonaktif",
                $qty === null => "qty \"{$data['sisa stok fifo']}\" tidak terbaca (titik = ribuan, koma = desimal)",
                $qty < 0 => "qty {$data['sisa stok fifo']} negatif",
                floor($qty) != $qty => "qty {$data['sisa stok fifo']} harus bulat",
                $tanggal === null => "tanggal FIFO \"{$data['tanggal fifo']}\" kosong atau tidak terbaca",
                $tanggal >= $besok => "tanggal FIFO {$data['tanggal fifo']} di masa depan",
                default => null,
            };

            if ($alasan) {
                // mb_scrub: sel bukan UTF-8 ikut dikutip dan tidak boleh merusak penyimpanan pesan di sesi.
                $salah[] = mb_scrub("Baris {$nomor}: {$alasan}.");

                continue;
            }

            if ($baru) {
                $barangBaru[$kodeBesar] ??= ['sku' => $kode, 'nama' => $nama];
            }

            $kunci = "{$lokasiId}|".($barang->id ?? "baru:{$kodeBesar}")."|{$tanggal}";
            $lots[$kunci] ??= [
                'lokasi_id' => (int) $lokasiId,
                'produk_id' => $barang ? (int) $barang->id : null,
                'baru' => $baru ? $kodeBesar : null,
                'tanggal_fifo' => $tanggal,
                'qty_sisa' => 0.0,
            ];
            $lots[$kunci]['qty_sisa'] = round($lots[$kunci]['qty_sisa'] + $qty, 2);

            if ($tanggalKosong) {
                $pengganti[$kunci] = true;
            }
        }

        if ($salah !== []) {
            $sisa = count($salah) - 20;

            throw ValidationException::withMessages(['file' => array_merge(
                array_slice($salah, 0, 20),
                $sisa > 0 ? ["Dan {$sisa} baris bermasalah lainnya."] : [],
            )]);
        }

        // File kosong tidak boleh diam-diam menghapus saldo awal yang sudah dimuat.
        if ($lots === []) {
            throw ValidationException::withMessages(['file' => 'File tidak berisi baris saldo yang dapat dimuat.']);
        }

        return ['lots' => array_values($lots), 'pengganti' => count($pengganti), 'baru' => $barangBaru];
    }
}
