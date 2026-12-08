<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>@yield('judul')</title>
    {{-- dompdf: tanpa flex/grid dan tanpa Tailwind. Tata letak memakai tabel. --}}
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #111827; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .judul-dokumen { text-align: center; font-size: 14pt; font-weight: bold; margin: 10px 0 12px; }
        .blok-judul { background: #1F3864; color: #ffffff; font-weight: bold; padding: 3px 5px; }
        .blok-isi { padding: 3px 5px; }
        .tabel th, .tabel td { border: 1px solid #9CA3AF; padding: 4px 5px; }
        .tabel thead { display: table-header-group; }
        .tabel thead th { background: #1F3864; color: #ffffff; text-align: center; }
        .tabel tr { page-break-inside: avoid; }
        /* Nama panjang tanpa spasi harus patah, bukan mendorong kolom lain keluar halaman. */
        .tabel td.nama { overflow-wrap: anywhere; }
        .kanan { text-align: right; }
        .tengah { text-align: center; }
        .angka { text-align: right; white-space: nowrap; }
        .tebal { font-weight: bold; }
        .kecil { font-size: 7.5pt; color: #6B7280; }
        .utuh { page-break-inside: avoid; }
        .ttd td { text-align: center; }
        .ttd .ruang { height: 60px; }
    </style>
</head>
<body>
    @include('pdf.partials.kop')
    @yield('isi')
</body>
</html>
