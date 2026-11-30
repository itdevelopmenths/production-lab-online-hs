# Periode OUT Analisa Impor: jumlah hari bergulir, diatur Manager

Tanggal: 2026-11-30 · Ukuran: perubahan kecil

## Intent

Periode OUT Analisa Impor saat ini = 4 bulan kalender mundur dari hari ini
(`DemandAduService::window()`, `WINDOW_MONTHS = 4`). Jumlah harinya berubah-ubah
(120–123) karena panjang bulan berbeda (Februari 28 hari, bulan 31 hari), sehingga
ADU impor (`OUT ÷ jumlah hari`) tidak konsisten antar bulan.

Yang diinginkan: periode = **N hari terakhir sampai hari ini**, N tetap dan bisa
diatur Manager dari UI. Default N = 122.

## Goals

- `imporWindow()` = `start = hari ini − (N − 1)`, `end = hari ini` (inklusif, N hari).
- N disimpan global (berlaku semua SKU impor) dan bisa diubah dari tab Impor.
- Hanya pemegang permission baru `analisa.periode_impor` yang bisa mengubah
  (default: Manager; Manager bypass via `Gate::before`). Role lain bisa diberi lewat matriks role.
- Perubahan N langsung menghitung ulang analisa impor.

## Non-goals

- Analisa Lokal tidak berubah: tetap `total 4 bulan ÷ 120` sesuai Excel.
- Tidak ada jumlah hari per SKU.
- Tidak ada rentang tanggal tetap (Mulai–Akhir).

## Anti-goals

- Dua mekanisme periode yang bisa saling tabrak (jumlah hari + tanggal Mulai/Akhir).
- Jendela tersembunyi: nilai yang dipakai rumus harus selalu terlihat di UI.

## Approaches

- **A. Setting global jumlah hari (dipilih).** Satu key di `analisa_setting`, panel kecil
  di tab Impor. Sederhana, konsisten, sesuai alasan user.
- B. Jumlah hari per SKU (`analisa_impor.jumlah_hari_periode`). Ditolak: Manager harus isi
  satu per satu, OUT harus dihitung per jendela per SKU, tidak dibutuhkan untuk konsistensi hari.
- C. Config/`.env`. Ditolak: Manager tidak bisa mengubah dari UI.

## Design

**Backend**
- `AnalisaService`: konstanta baru `SETTING_IMPOR_JUMLAH_HARI = 'impor_jumlah_hari'`,
  `DEFAULT_IMPOR_JUMLAH_HARI = 122`. `imporWindow()` membaca N (fallback 122 bila kosong/invalid),
  lalu `demand()->windowBetween(today − (N−1), today)`. Return tetap
  `{start, end, days, custom}`; `custom` = N ≠ default.
- `DemandAduService`: tidak berubah (`window()` tetap dipakai lokal).
- `AnalisaController::updateImporPeriode` diganti menerima `jumlah_hari`
  (`required|integer|min:30|max:365`), atau `reset: true` untuk kembali ke 122.
  `jumlah_hari` kosong/null tanpa `reset` ditolak 422 (string kosong tidak boleh diam-diam mereset). Simpan setting,
  `generateImpor()` di transaksi yang sama (seperti sekarang). `authorize('analisa.periode_impor')`.
- Route `analisa.impor-periode.update` dipertahankan (nama & URL), middleware diganti
  `can:analisa.periode_impor`.
- `imporPeriodeMeta()` tambah `default_hari` (122), `min_hari` (30), `max_hari` (365) di samping
  `mulai/akhir/jumlah_hari/custom`. `jumlah_hari` selalu = N, jadi tidak perlu field `jumlah_hari_setting` terpisah.
  UI mengambil batas input dari `min_hari`/`max_hari`, bukan angka tertulis.

**Hapus mekanisme lama**
- Konstanta & pembacaan `SETTING_IMPOR_PERIODE_MULAI/AKHIR` dihapus.
- Migration: hapus baris `analisa_setting` dengan key `impor_periode_mulai` dan
  `impor_periode_akhir` (menutup bug jendela basi dari tanggal custom lama).

**Permission**
- `analisa.periode_impor` => "Atur Jumlah Hari Periode Impor" di `PermissionCatalogService`
  (grup `analisa`) dan `PermissionSeeder` (tidak di-assign ke role non-manager).
- Untuk DB produksi: permission dibuat lewat migration/seeder yang aman dijalankan ulang
  (`firstOrCreate`), karena deploy hanya menjalankan `migrate`.

**UI (tab Impor, `partials/table-impor.blade.php` + `index.blade.php`)**
- Panel di atas sub-navigasi, terlihat semua user dengan `analisa.view`:
  `Periode OUT: 2026-08-01 ~ 2026-11-30 (122 hari) · default / diatur manual`.
- Di dalam `@can('analisa.periode_impor')`: input angka (min 30, max 365) + "Terapkan"
  + "Reset ke 122" (tampil bila custom).
- JS: ganti `imporPeriodeForm {mulai, akhir}` / `imporPeriodeHari()` dengan
  `imporJumlahHariForm`; `simpanImporPeriode(reset)` kirim `{ jumlah_hari }`.
  Cek `res.ok` sebelum `res.json()`.
- Fallback `122` di JS (`simulasiImporJumlahHari`) dan di `AnalisaService:636`,
  `AnalisaController:841` memakai konstanta/meta, bukan angka lepas.

**Tests**
- Update `tests/Feature/AnalisaImporPeriodeTest.php`: default 122 hari & `start = today − 121`;
  set 90 → window 90 hari & ADU = OUT/90; reset → 122; validasi min/max;
  user tanpa `analisa.periode_impor` (mis. purchasing) dapat 403; manager boleh.
- Cek `AnalisaImporFinalReviewTest` tetap hijau.

## Calls saya (bisa dikoreksi)

- Batas N: 30–365 hari.
- `custom` = N ≠ 122.
- Panel info tampil untuk semua user analisa; form hanya untuk pemegang permission.
- Nama & URL route lama dipakai ulang.
