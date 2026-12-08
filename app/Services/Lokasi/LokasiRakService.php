<?php

namespace App\Services\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\LokasiRak;
use App\Models\StokLokasi;
use Illuminate\Support\Facades\DB;

/** Master lokasi rak: tambah, ubah, hapus, dan import dari sheet MASTER LOKASI. */
class LokasiRakService
{
    private const KOLOM_IMPORT = ['kode lokasi', 'rak', 'level', 'bin'];

    public function __construct(private LokasiService $lokasiRak, private CadanganService $cadangan) {}

    public function simpan(int $gudangId, array $data, ?LokasiRak $lokasi = null): LokasiRak
    {
        if ($lokasi?->areaPenerimaan()) {
            throw new LokasiException('Area Penerimaan (RCV) tidak dapat diubah atau dinonaktifkan.');
        }

        [$rak, $level, $bin, $kode] = $this->bentukKode($data['rak'] ?? '', $data['level'] ?? '', $data['bin'] ?? '');
        $gudangId = $lokasi->gudang_id ?? $gudangId;
        $aktif = (bool) ($data['is_active'] ?? true);

        return DB::transaction(function () use ($data, $lokasi, $gudangId, $rak, $level, $bin, $kode, $aktif) {
            if (LokasiRak::where('gudang_id', $gudangId)->where('kode', $kode)->when($lokasi, fn ($q) => $q->whereKeyNot($lokasi->id))->exists()) {
                throw new LokasiException("Lokasi {$kode} sudah ada di gudang ini.");
            }

            if ($lokasi && ! $aktif && $this->berisi($lokasi)) {
                throw new LokasiException("Lokasi {$lokasi->kode} masih berisi stok. Pindahkan dulu isinya sebelum dinonaktifkan.");
            }

            if ($lokasi && ($data['tipe'] ?? null) === LokasiRak::TIPE_KARANTINA) {
                $lotIds = StokLokasi::where('lokasi_id', $lokasi->id)->lockForUpdate()->pluck('id')->all();

                if ($this->cadangan->perLot($lotIds) !== []) {
                    throw new LokasiException("Lokasi {$lokasi->kode} sedang dicadangkan Picking List {$this->cadangan->nomorPenahan($lotIds)}. Selesaikan atau batalkan dulu.");
                }
            }

            if ($lokasi && $lokasi->kode !== $kode && $this->pernahDipakai($lokasi)) {
                throw new LokasiException("Kode lokasi {$lokasi->kode} tidak dapat diubah karena sudah punya riwayat. Nonaktifkan lalu buat lokasi baru.");
            }

            $lokasi ??= new LokasiRak(['gudang_id' => $gudangId]);
            $lokasi->fill([
                'kode' => $kode,
                'rak' => $rak,
                'level' => $level,
                'bin' => $bin,
                'tipe' => ($data['tipe'] ?? null) === LokasiRak::TIPE_KARANTINA ? LokasiRak::TIPE_KARANTINA : LokasiRak::TIPE_SIMPAN,
                'is_active' => $aktif,
                'keterangan' => $data['keterangan'] ?? null,
            ])->save();

            $this->lokasiRak->areaPenerimaan($gudangId);

            return $lokasi;
        });
    }

    public function hapus(LokasiRak $lokasi): void
    {
        if ($lokasi->areaPenerimaan()) {
            throw new LokasiException('Area Penerimaan (RCV) tidak dapat dihapus.');
        }

        if ($this->pernahDipakai($lokasi)) {
            throw new LokasiException("Lokasi {$lokasi->kode} sudah punya riwayat sehingga tidak dapat dihapus. Nonaktifkan bila sudah tidak dipakai.");
        }

        $lokasi->delete();
    }

    /**
     * Seluruh file diperiksa dulu; satu baris salah membatalkan semuanya.
     *
     * @return array{dibuat: int, dilewati: int}
     */
    public function importCsv(int $gudangId, string $path): array
    {
        $baris = BacaCsv::baris($path);

        if ($baris === [] || array_diff(self::KOLOM_IMPORT, array_keys(reset($baris))) !== []) {
            throw new LokasiException('File harus berisi kolom Kode Lokasi, Rak, Level, Bin dan minimal satu baris data.');
        }

        $baru = [];
        $salah = [];

        foreach ($baris as $nomor => $data) {
            if ($data['kode lokasi'].$data['rak'].$data['level'].$data['bin'] === '') {
                continue;
            }

            try {
                [$rak, $level, $bin, $kode] = $this->bentukKode($data['rak'], $data['level'], $data['bin']);
            } catch (LokasiException $e) {
                $salah[] = "baris {$nomor}: {$e->getMessage()}";

                continue;
            }

            if (mb_strtoupper($data['kode lokasi']) !== $kode) {
                $salah[] = "baris {$nomor}: Kode Lokasi \"{$data['kode lokasi']}\" tidak sama dengan {$kode}";
            } elseif (isset($baru[$kode])) {
                $salah[] = "baris {$nomor}: kode {$kode} ganda di dalam file";
            } else {
                $baru[$kode] = compact('kode', 'rak', 'level', 'bin');
            }
        }

        if ($salah !== []) {
            $sisa = count($salah) - 10;

            throw new LokasiException('Import dibatalkan, tidak ada lokasi yang disimpan: '.implode('; ', array_slice($salah, 0, 10)).($sisa > 0 ? "; dan {$sisa} baris lain" : '').'.');
        }

        return DB::transaction(function () use ($gudangId, $baru) {
            $ada = LokasiRak::where('gudang_id', $gudangId)->pluck('kode')->flip();
            $dibuat = array_diff_key($baru, $ada->all());

            foreach ($dibuat as $data) {
                LokasiRak::create($data + ['gudang_id' => $gudangId, 'tipe' => LokasiRak::TIPE_SIMPAN, 'is_active' => true]);
            }

            $this->lokasiRak->areaPenerimaan($gudangId);

            return ['dibuat' => count($dibuat), 'dilewati' => count($baru) - count($dibuat)];
        });
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} rak, level, bin, kode */
    private function bentukKode(string $rak, string $level, string $bin): array
    {
        $bagian = array_map(fn ($nilai) => mb_strtoupper(trim($nilai)), [$rak, $level, $bin]);

        foreach ($bagian as $nilai) {
            if (! preg_match('/^[A-Z0-9]{1,10}$/', $nilai)) {
                throw new LokasiException('Rak, Level, dan Bin wajib diisi huruf atau angka tanpa spasi (maksimal 10 karakter).');
            }
        }

        $kode = implode('-', $bagian);

        if (strlen($kode) > 30) {
            throw new LokasiException("Kode lokasi {$kode} lebih dari 30 karakter.");
        }

        return [...$bagian, $kode];
    }

    private function berisi(LokasiRak $lokasi): bool
    {
        return DB::table('stok_lokasi')->where('lokasi_id', $lokasi->id)->where('qty_sisa', '>', 0)->exists();
    }

    private function pernahDipakai(LokasiRak $lokasi): bool
    {
        return DB::table('stok_lokasi')->where('lokasi_id', $lokasi->id)->exists()
            || DB::table('mutasi_lokasi')->where('dari_lokasi_id', $lokasi->id)->orWhere('ke_lokasi_id', $lokasi->id)->exists();
    }
}
