# Rincian Bahan PDF Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `purchasing.rincian-bahan` menghasilkan PDF berformat sama dengan Surat Jalan.

**Architecture:** Controller `PurchasingController::rincianBahan` tetap menentukan jenis dan approval, lalu merender `pdf.rincian-bahan` lewat dompdf. View baru memakai `pdf.layout`; view HTML lama dihapus.

**Tech Stack:** Laravel 13, barryvdh/laravel-dompdf (sudah terpasang).

**Spec:** [docs/superpowers/specs/2026-12-10-rincian-bahan-pdf-design.md](../specs/2026-12-10-rincian-bahan-pdf-design.md)

## Global Constraints

- Tanpa harga dan tanpa catatan internal PO.
- Route, izin (`purchasing.edit`), dan syarat `jenisRincianBahan()` tidak berubah.
- CSS dompdf: tanpa flex, grid, dan Tailwind.

## Review Focus

- Satuan beli berbeda dari satuan dasar: qty dasar tetap tercetak.
- Bahan banyak (lebih dari satu halaman): kepala tabel berulang, tanda tangan tidak terpotong (dijamin kelas `.tabel` dan `.utuh`).
- Nama bahan panjang tanpa spasi: patah di kolomnya (kelas `.nama`).
- `no_po` berisi `/`: nama file tetap valid.
- PO tanpa bahan: baris "PO ini belum punya bahan."

---

### Task 1: PDF Rincian Bahan

**Files:**
- Create: `resources/views/pdf/rincian-bahan.blade.php`
- Modify: `app/Http/Controllers/PurchasingController.php` (`rincianBahan`)
- Delete: `resources/views/purchasing/rincian-bahan.blade.php`
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (paragraf "Lembar Rincian Bahan"), `CLAUDE.md` (daftar dokumen PDF)
- Test: `tests/Feature/PurchasingRincianBahanTest.php`

**Interfaces:**
- Consumes: `pdf.layout`, data view `['po' => PurchaseOrder, 'jenis' => 'permintaan'|'pemesanan', 'approval' => ?PoStage]`.
- Produces: respons `application/pdf` inline bernama `Rincian-Bahan-{no_po}.pdf` (`/` dan `\` menjadi `-`).

- [ ] **Step 1:** Ubah test: helper `lembar()` memeriksa header PDF lalu mengembalikan `TestView` dari data view yang sama; tambah assert nama file, "SATUAN", "Total Item", "Dikonfirmasi Oleh", kop perusahaan.
- [ ] **Step 2:** `php artisan test tests/Feature/PurchasingRincianBahanTest.php` harus FAIL.
- [ ] **Step 3:** Buat view PDF, ubah controller, hapus view lama.
- [ ] **Step 4:** Test yang sama harus PASS; lalu `php artisan test` penuh.
- [ ] **Step 5:** Perbarui dokumen, `graphify update .`. Commit menunggu permintaan user.
