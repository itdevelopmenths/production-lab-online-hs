<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Rules\QtyBulat;
use App\Services\Authorization\LocationScopeService;
use App\Services\Lokasi\BacaCsv;
use App\Services\Lokasi\CadanganService;
use App\Services\Lokasi\LokasiQuery;
use App\Services\Lokasi\LokasiRingkasanService;
use App\Services\Lokasi\LokasiService;
use App\Support\UiTableHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class StokLokasiController extends Controller
{
    public const TAB = [
        'lokasi' => 'Stok per Lokasi',
        'fifo' => 'Stok FIFO',
        'belum' => 'Belum Ditempatkan',
        'mutasi' => 'Log Mutasi Lokasi',
    ];

    /** Kolom layar dan export: kunci data => judul. */
    private const KOLOM = [
        'lokasi' => ['kode_lokasi' => 'Kode Lokasi', 'sku' => 'Kode Barang', 'nama_barang' => 'Nama Barang', 'qty' => 'Stok Saat Ini', 'satuan' => 'Satuan', 'keterangan' => 'Keterangan'],
        'fifo' => ['sku' => 'Kode Barang', 'nama_barang' => 'Nama Barang', 'tanggal_fifo' => 'Tanggal FIFO', 'kode_lokasi' => 'Lokasi', 'qty' => 'Sisa Stok', 'dicadangkan' => 'Dicadangkan', 'tersedia' => 'Tersedia', 'no_po' => 'Nomor PO'],
        'belum' => ['sku' => 'Kode Barang', 'nama_barang' => 'Nama Barang', 'tanggal_fifo' => 'Tanggal FIFO', 'qty' => 'Qty', 'satuan' => 'Satuan', 'umur' => 'Umur (hari)', 'no_po' => 'Nomor PO'],
        'mutasi' => ['tanggal' => 'Tanggal', 'sku' => 'Kode', 'nama_barang' => 'Nama', 'qty' => 'Qty', 'satuan' => 'Satuan', 'gudang_dari' => 'Gudang Dari', 'dari' => 'Lokasi Dari', 'gudang_ke' => 'Gudang Ke', 'ke' => 'Lokasi Ke', 'jenis' => 'Jenis', 'keterangan' => 'Keterangan', 'tanggal_fifo' => 'Tanggal FIFO', 'referensi' => 'Referensi', 'pencatat' => 'Pencatat'],
    ];

    public function __construct(private LokasiQuery $query, private LocationScopeService $scope) {}

    public function index(Request $request, LokasiRingkasanService $ringkasan): View
    {
        $tab = array_key_exists($request->query('tab', 'lokasi'), self::TAB) ? $request->query('tab', 'lokasi') : 'lokasi';
        $ids = $this->scope->getAccessibleWarehouseIds($request->user());

        $gudangs = Gudang::where('pakai_lokasi_rak', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('nama')->get(['id', 'nama']);
        $lokasi = LokasiRak::whereIn('gudang_id', $gudangs->pluck('id'))->orderBy('kode')
            ->select(['id', 'gudang_id', 'kode', 'rak', 'tipe', 'is_active'])
            ->denganTerisi()
            ->get();
        // Modal Pindah yang ditolak dibuka lagi, selama lotnya masih ada dan boleh diakses.
        $lotLama = old('_modal') === 'pindah'
            ? $this->query->stokFifo($ids)->where('stok_lokasi.id', (int) old('stok_lokasi_id'))->first()
            : null;

        $filter = $this->filter($request);
        $lokasiGudang = $filter['gudang_id'] ? $lokasi->where('gudang_id', $filter['gudang_id']) : $lokasi;

        return view('stok.lokasi.index', [
            'tab' => $tab,
            'daftarTab' => self::TAB,
            'kolom' => $this->kolom($tab, $request),
            'adaAksi' => $this->adaAksi($tab, $request),
            'namaGudang' => $this->tampilkanGudang($request) ? $gudangs->pluck('nama', 'id') : null,
            'lokasiPilihan' => $lokasiGudang,
            'gudangs' => $gudangs,
            // Pilihan tujuan modal Pindah: rak kosong dulu, RCV paling bawah; urutan kode tetap di tiap kelompok.
            'lokasiTujuan' => $lokasi->where('is_active', true)->sortBy(fn (LokasiRak $l) => [$l->areaPenerimaan(), $l->terisi])->values(),
            'lotLama' => $lotLama ? $this->detailLot($lotLama) : null,
            'rak' => $lokasiGudang->pluck('rak')->filter()->unique()->values(),
            'kategori' => Kategori::where('dicatat_di_rak', true)->orderBy('nama')->pluck('nama', 'id'),
            'produk' => $request->filled('produk_id') ? Produk::find($request->integer('produk_id')) : null,
            'filter' => $filter,
            'ringkasanRak' => $ringkasan->untuk($ids),
        ]);
    }

    public function data(Request $request, string $tab): JsonResponse
    {
        $table = DataTables::eloquent($this->kueri($request, $tab))
            ->filter(fn ($q) => $this->cariDi($q, (string) $request->input('search.value'), $tab));

        $kunciKolom = array_keys($this->kolom($tab, $request));

        foreach ($kunciKolom as $kunci) {
            $table->addColumn($kunci, fn ($baris) => $this->nilai($baris, $kunci));
        }

        $bolehPindah = $request->user()->can('lokasi.mutasi');
        $ids = $this->scope->getAccessibleWarehouseIds($request->user());

        return $table
            ->addColumn('action', fn ($baris) => match (true) {
                ! $bolehPindah => '',
                $tab === 'lokasi' => $this->tombolPindahLokasi($baris, $ids),
                $tab !== 'mutasi' => $this->tombolPindah($baris, $tab),
                default => '',
            })
            ->only([...$kunciKolom, 'action'])
            ->rawColumns(['action'])
            ->toJson();
    }

    public function export(Request $request, string $tab): StreamedResponse
    {
        $query = $this->kueri($request, $tab);
        $this->cariDi($query, (string) $request->query('cari'), $tab);
        $kolom = $this->kolom($tab, $request);

        return response()->streamDownload(function () use ($query, $kolom) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            // Pemisah ';' agar Excel berbahasa Indonesia langsung membagi kolom.
            fputcsv($out, array_values($kolom), ';', '"', '');

            foreach ($query->get() as $baris) {
                fputcsv($out, array_map(function (string $kunci) use ($baris) {
                    $nilai = $this->nilai($baris, $kunci);

                    return is_string($nilai) ? BacaCsv::amankan($nilai) : $nilai;
                }, array_keys($kolom)), ';', '"', '');
            }

            fclose($out);
        }, "stok-rak-{$tab}-".now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pindah(Request $request, LokasiService $lokasiRak): RedirectResponse
    {
        $data = $request->validate([
            'stok_lokasi_id' => ['required', 'integer', 'exists:stok_lokasi,id'],
            'tujuan' => ['required', 'array', 'min:1'],
            'tujuan.*.lokasi_id' => ['required', 'integer'],
            'tujuan.*.qty' => ['required', 'numeric', 'gt:0', new QtyBulat],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], [], ['tujuan.*.lokasi_id' => 'Lokasi Tujuan', 'tujuan.*.qty' => 'Qty']);

        $gudangId = (int) StokLokasi::whereKey($data['stok_lokasi_id'])->value('gudang_id');
        abort_unless($this->scope->canAccessWarehouse($request->user(), $gudangId), 403, 'Anda tidak memiliki akses ke gudang ini.');

        $lokasiRak->pindah(
            (int) $data['stok_lokasi_id'],
            array_values($data['tujuan']),
            $data['catatan'] ?? null,
            $request->user()->can('lokasi.koreksi'),
        );

        return back()->with('success', 'Barang berhasil dipindahkan.');
    }

    /**
     * Kolom layar dan export; "Gudang" ditambahkan hanya bila isinya bisa berasal dari beberapa gudang.
     * Log mutasi tidak memakainya karena sudah menyebut gudang asal dan tujuan per baris.
     */
    private function kolom(string $tab, Request $request): array
    {
        abort_unless(array_key_exists($tab, self::TAB), 404);

        return ($tab !== 'mutasi' && $this->tampilkanGudang($request) ? ['gudang' => 'Gudang'] : []) + self::KOLOM[$tab];
    }

    /** Tab FIFO dan Belum Ditempatkan selalu punya kolom Aksi; Stok per Lokasi hanya untuk yang boleh memindah. */
    private function adaAksi(string $tab, Request $request): bool
    {
        return match ($tab) {
            'fifo', 'belum' => true,
            'lokasi' => $request->user()->can('lokasi.mutasi'),
            default => false,
        };
    }

    private function tampilkanGudang(Request $request): bool
    {
        if ($request->integer('gudang_id')) {
            return false;
        }

        $ids = $this->scope->getAccessibleWarehouseIds($request->user());

        return Gudang::where('pakai_lokasi_rak', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->count() > 1;
    }

    /** Pencarian tabel; dipakai juga oleh export supaya isinya sama dengan layar. */
    private function cariDi(Builder $q, string $cari, string $tab): void
    {
        foreach (array_filter(explode(' ', mb_strtolower(trim($cari)))) as $kata) {
            $q->where(fn ($q) => $q
                ->whereRaw('LOWER(produk.sku) LIKE ?', ["%{$kata}%"])
                ->orWhereRaw('LOWER(produk.nama) LIKE ?', ["%{$kata}%"])
                ->when($tab !== 'mutasi', fn ($q) => $q->orWhereRaw('LOWER(lokasi_rak.kode) LIKE ?', ["%{$kata}%"]))
                ->when($tab === 'mutasi', fn ($q) => $q
                    ->orWhereRaw('LOWER(dari.kode) LIKE ?', ["%{$kata}%"])
                    ->orWhereRaw('LOWER(ke.kode) LIKE ?', ["%{$kata}%"])));
        }
    }

    private function kueri(Request $request, string $tab): Builder
    {
        abort_unless(array_key_exists($tab, self::TAB), 404);

        $ids = $this->scope->getAccessibleWarehouseIds($request->user());
        $filter = $this->filter($request);

        return match ($tab) {
            'lokasi' => $this->query->stokPerLokasi($ids, $filter),
            'fifo' => $this->query->stokFifo($ids, $filter),
            'belum' => $this->query->belumDitempatkan($ids, $filter),
            'mutasi' => $this->query->mutasi($ids, $filter),
        };
    }

    private function filter(Request $request): array
    {
        $gudangId = $request->integer('gudang_id') ?: null;
        $lokasiId = $request->integer('lokasi_id') ?: null;

        // Ganti gudang tetap membawa lokasi lama, yang tidak lagi tampil di dropdown.
        if ($gudangId && $lokasiId && ! LokasiRak::whereKey($lokasiId)->where('gudang_id', $gudangId)->exists()) {
            $lokasiId = null;
        }

        $rak = $request->string('rak')->toString() ?: null;

        if ($gudangId && $rak && ! LokasiRak::where('gudang_id', $gudangId)->where('rak', $rak)->exists()) {
            $rak = null;
        }

        return [
            'gudang_id' => $gudangId,
            'produk_id' => $request->integer('produk_id') ?: null,
            'lokasi_id' => $lokasiId,
            'kategori_id' => $request->integer('kategori_id') ?: null,
            'rak' => $rak,
            'status_bin' => $request->string('status_bin')->toString() ?: null,
        ];
    }

    /** Nilai satu sel, sama untuk layar dan export. */
    private function nilai(object $baris, string $kunci): string|float
    {
        return match ($kunci) {
            'gudang' => (string) $baris->nama_gudang,
            'qty' => (float) ($baris->qty_sisa ?? $baris->qty),
            'dicadangkan', 'tersedia' => round((float) $baris->{$kunci}, 2),
            'umur' => (float) floor($baris->created_at->diffInDays(now())),
            'tanggal_fifo' => Carbon::parse($baris->tanggal_fifo)->toDateString(),
            'tanggal' => Carbon::parse($baris->tanggal)->toDateString(),
            'gudang_dari', 'gudang_ke' => $this->gudangMutasi($baris, $kunci),
            'dari' => $baris->kode_dari ?? '-',
            'ke' => $baris->kode_ke ?? '-',
            'keterangan' => (string) ($baris->getAttribute('keterangan') ?? $baris->getAttribute('catatan') ?? ''),
            'referensi' => $baris->no_dokumen ?? ucwords(str_replace('_', ' ', (string) $baris->referensi_tipe)),
            'pencatat' => $baris->nama_pencatat ?? '-',
            'no_po' => $baris->no_po ?? '-',
            default => (string) ($baris->getAttribute($kunci) ?? '-'),
        };
    }

    /** Mutasi transfer menyebut kedua gudang; selain itu hanya sisi yang punya lokasi rak. */
    private function gudangMutasi(object $baris, string $kunci): string
    {
        $keluarDariSini = $kunci === 'gudang_dari';

        if ($baris->nama_gudang_tujuan_transfer !== null) {
            // Pembatalan membalik arah: barang kembali ke gudang asal transfer.
            $pakaiAsal = $keluarDariSini !== ($baris->referensi_tipe === 'transfer_batal');

            return (string) (($pakaiAsal ? $baris->nama_gudang_asal_transfer : $baris->nama_gudang_tujuan_transfer) ?? '-');
        }

        $lokasiId = $keluarDariSini ? $baris->dari_lokasi_id : $baris->ke_lokasi_id;

        return $lokasiId ? (string) $baris->nama_gudang : '-';
    }

    /** Isi modal Pindah; `$lot` berasal dari LokasiQuery::stokFifo. */
    private function detailLot(StokLokasi $lot): array
    {
        $dicadangkan = round((float) $lot->dicadangkan, 2);

        return [
            'id' => $lot->id,
            'gudang_id' => $lot->gudang_id,
            'lokasi_id' => $lot->lokasi_id,
            'qty' => $lot->qty_sisa,
            'dicadangkan' => $dicadangkan,
            'tersedia' => round((float) $lot->tersedia, 2),
            'penahan' => $dicadangkan > 0 ? app(CadanganService::class)->nomorPenahan([$lot->id]) : '',
            'label' => "{$lot->sku} · {$lot->kode_lokasi} · FIFO ".$lot->tanggal_fifo->toDateString(),
            'pilihan' => 'FIFO '.$lot->tanggal_fifo->toDateString().($lot->no_po ? " · {$lot->no_po}" : ''),
        ];
    }

    /** Satu baris Stok per Lokasi bisa berisi beberapa lot: semuanya dikirim ke form untuk dipilih. */
    private function tombolPindahLokasi(object $baris, ?array $gudangIds): string
    {
        if (! $baris->produk_id) {
            return '';
        }

        $lots = $this->query->stokFifo($gudangIds, ['lokasi_id' => $baris->lokasi_id, 'produk_id' => $baris->produk_id])->get()
            ->map(fn (StokLokasi $lot) => $this->detailLot($lot));
        // Bawaan: lot tertua yang masih punya qty bebas.
        $bawaan = $lots->first(fn (array $lot) => $lot['tersedia'] > 0) ?? $lots->first();

        return $this->tombol($bawaan + ['lots' => $lots->all()], 'Pindah');
    }

    private function tombolPindah(StokLokasi $lot, string $tab): string
    {
        return $this->tombol($this->detailLot($lot), $tab === 'belum' ? 'Tempatkan' : 'Pindah');
    }

    private function tombol(array $detail, string $judul): string
    {
        $detail = json_encode($detail, JSON_THROW_ON_ERROR);

        return UiTableHelper::actionGroup([
            '<button type="button" onclick="'.e("window.dispatchEvent(new CustomEvent('pindah-lot', {detail: {$detail}}))").'" class="text-xs font-medium underline underline-offset-4 cursor-pointer">'.$judul.'</button>',
        ]);
    }
}
