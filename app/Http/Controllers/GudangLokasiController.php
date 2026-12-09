<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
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

        return view('gudang.lokasi', [
            'gudang' => $gudang,
            'jumlahLot' => StokLokasi::where('gudang_id', $gudang->id)->where('qty_sisa', '>', 0)->count(),
            'selisih' => $this->saldoAwal->selisih($gudang->id),
            'aktivasiDibuka' => (bool) config('lokasi.aktivasi_dibuka'),
        ]);
    }

    public function muat(Request $request, Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'tanggal_pengganti' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], ['file' => 'File CSV', 'tanggal_pengganti' => 'Tanggal untuk lot tanpa tanggal']);

        $tanggal = $data['tanggal_pengganti'] ?? null;
        $hasil = $this->saldoAwal->muat($gudang->id, $request->file('file')->getRealPath(), $tanggal);

        $pesan = "Saldo awal dimuat: {$hasil['lot']} lot, total ".number_format($hasil['total'], 0, ',', '.').' pcs.';
        if ($hasil['lot_tanggal_pengganti'] > 0) {
            $pesan .= " {$hasil['lot_tanggal_pengganti']} lot memakai tanggal ".Carbon::parse($tanggal)->format('d/m/Y').'.';
        }

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', $pesan);
    }

    public function aktifkan(Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $this->saldoAwal->aktifkan($gudang->id);

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', 'Lokasi rak diaktifkan.');
    }

    public function nonaktifkan(Gudang $gudang): RedirectResponse
    {
        $this->pastikanAkses($gudang);
        $this->saldoAwal->nonaktifkan($gudang->id);

        return redirect()->route('gudang.lokasi.show', $gudang)->with('success', 'Lokasi rak dinonaktifkan.');
    }

    private function pastikanAkses(Gudang $gudang): void
    {
        abort_unless($this->scope->canAccessWarehouse(auth()->user(), $gudang->id), 403, 'Anda tidak memiliki akses ke gudang ini.');
    }
}
