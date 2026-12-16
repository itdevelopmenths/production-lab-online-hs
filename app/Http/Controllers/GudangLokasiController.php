<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\StokLokasi;
use App\Services\Authorization\LocationScopeService;
use App\Services\Lokasi\SaldoAwalLokasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Saldo awal dan aktivasi lokasi rak per gudang. */
class GudangLokasiController extends Controller
{
    public function __construct(private SaldoAwalLokasiService $saldoAwal, private LocationScopeService $scope) {}

    public function show(Gudang $gudang): View
    {
        $this->pastikanAkses($gudang);

        $selisih = $this->saldoAwal->selisih($gudang->id);

        return view('gudang.lokasi', [
            'gudang' => $gudang,
            'jumlahLot' => StokLokasi::where('gudang_id', $gudang->id)->where('qty_sisa', '>', 0)->count(),
            'selisih' => $selisih,
            'rencana' => $this->saldoAwal->rencanaAktivasi($gudang->id, $selisih),
            'aktivasiDibuka' => (bool) config('lokasi.aktivasi_dibuka'),
            'bolehLengkap' => $this->bolehLengkap(),
            'kategoriRak' => Kategori::where('dicatat_di_rak', true)->orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    public function muat(Request $request, Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'tanggal_pengganti' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'lengkap' => ['nullable', 'boolean'],
            'kategori_id' => ['nullable', 'integer'],
        ], [], ['file' => 'File CSV', 'tanggal_pengganti' => 'Tanggal untuk lot tanpa tanggal']);

        $lengkap = $request->boolean('lengkap');
        abort_if($lengkap && ! $this->bolehLengkap(), 403, 'Anda tidak memiliki izin membuat barang dan mengubah stok.');

        $tanggal = $data['tanggal_pengganti'] ?? null;
        $kategoriId = isset($data['kategori_id']) ? (int) $data['kategori_id'] : null;
        $hasil = $this->saldoAwal->muat($gudang->id, $request->file('file')->getRealPath(), $tanggal, $lengkap, $kategoriId);

        $pesan = "Saldo awal dimuat: {$hasil['lot']} lot, total ".number_format($hasil['total'], 0, ',', '.').' pcs.';
        if ($hasil['lot_tanggal_pengganti'] > 0) {
            $pesan .= " {$hasil['lot_tanggal_pengganti']} lot memakai tanggal ".Carbon::parse($tanggal)->format('d/m/Y').'.';
        }

        if ($hasil['barang_baru'] !== []) {
            $pesan .= ' '.count($hasil['barang_baru']).' barang baru: '.implode(', ', $hasil['barang_baru']).'.';
        }

        if ($hasil['dinolkan'] !== []) {
            $pesan .= ' Stok '.count($hasil['dinolkan']).' barang yang tidak ada lagi di file dinolkan: '.implode(', ', $hasil['dinolkan']).'.';
        }

        // Notifikasi sukses hilang sendiri setelah beberapa detik; ringkasan perlu bisa dicocokkan.
        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', $pesan)->with('ringkasan_saldo', $pesan);
    }

    public function isiRcv(Request $request, Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $data = $request->validate(
            ['tanggal_fifo' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            [],
            ['tanggal_fifo' => 'Tanggal FIFO'],
        );

        $hasil = $this->saldoAwal->isiSelisihKeRcv($gudang->id, $data['tanggal_fifo']);

        // Gudang aktif bisa berisi barang bersatuan lain (ml, gram), jadi totalnya tanpa "pcs".
        $total = number_format($hasil['total'], floor($hasil['total']) == $hasil['total'] ? 0 : 2, ',', '.');
        $pesan = "{$hasil['lot']} lot dimasukkan ke RCV, total {$total}.";

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', $pesan)->with('ringkasan_saldo', $pesan);
    }

    public function aktifkan(Request $request, Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $data = $request->validate(
            ['tanggal_fifo' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            [],
            ['tanggal_fifo' => 'Tanggal FIFO'],
        );

        $hasil = $this->saldoAwal->aktifkan($gudang->id, $data['tanggal_fifo']);
        $pesan = "Lokasi rak diaktifkan. {$hasil['masuk']} barang masuk RCV, {$hasil['dikurangi']} barang lotnya dikurangi.";

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', $pesan)->with('ringkasan_saldo', $pesan);
    }

    public function nonaktifkan(Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $this->saldoAwal->nonaktifkan($gudang->id);

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', 'Lokasi rak dinonaktifkan.');
    }

    /** Mode lengkap membuat barang dan mengubah stok, jadi butuh kedua izin itu. */
    private function bolehLengkap(): bool
    {
        return auth()->user()->can('produk.bahan.create') && auth()->user()->can('stok.opname');
    }

    private function pastikanAkses(Gudang $gudang): void
    {
        abort_unless($this->scope->canAccessWarehouse(auth()->user(), $gudang->id), 403, 'Anda tidak memiliki akses ke gudang ini.');
    }
}
