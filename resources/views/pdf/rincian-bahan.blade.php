@extends('pdf.layout')

@section('judul', 'Rincian Bahan '.$po->no_po)

@section('isi')
    @php
        if ($jenis === 'permintaan') {
            $keterangan = 'Bukan PO resmi, menunggu konfirmasi';
        } else {
            $keterangan = $approval?->picUser && $approval->waktu_selesai
                ? 'Disetujui '.$approval->picUser->name.', '.$approval->waktu_selesai->format('d/m/Y')
                : 'Disetujui Manager';
        }
        $desimal = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',');
    @endphp

    <div class="judul-dokumen">{{ $jenis === 'permintaan' ? 'RINCIAN PERMINTAAN BAHAN' : 'RINCIAN PEMESANAN BAHAN' }}</div>

    <table style="margin-bottom: 10px;">
        <tr>
            <td class="tebal">{{ $keterangan }}</td>
            <td style="width: 45%;">
                <table>
                    <tr><td class="tebal" style="width: 90px;">No. Ref</td><td>: {{ $po->no_po }}</td></tr>
                    <tr><td class="tebal">Tanggal</td><td>: {{ $po->tanggal?->format('d/m/Y') ?? '—' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 10px;">
        <tr>
            <td style="width: 48%;">
                <div class="blok-judul">KEPADA (SUPPLIER)</div>
                <div class="blok-isi tebal">{{ $po->supplier?->nama ?? '—' }}</div>
            </td>
            <td></td>
        </tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th style="width: 24px;">NO</th>
                <th style="width: 70px;">KODE</th>
                <th>NAMA BAHAN</th>
                <th style="width: 48px;">SATUAN</th>
                <th style="width: 68px;">QTY</th>
                <th style="width: 120px;">KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @forelse($po->items as $item)
                @php
                    $satuanDasar = $item->produk?->satuan ?? '';
                    // Satuan beli yang berbeda dari satuan dasar: qty dasar tetap dicetak.
                    $konversi = $item->qty_satuan_beli && $item->satuan_beli
                        && strtolower($item->satuan_beli) !== strtolower($satuanDasar);
                @endphp
                <tr>
                    <td class="tengah">{{ $loop->iteration }}</td>
                    <td>{{ strtoupper($item->produk?->sku ?? '—') }}</td>
                    <td class="nama">{{ $item->produk?->nama ?? '—' }}</td>
                    <td class="tengah">{{ $konversi ? $item->satuan_beli : $satuanDasar }}</td>
                    <td class="angka">{{ $desimal($konversi ? $item->qty_satuan_beli : $item->qty) }}@if($konversi)<div class="kecil">({{ $desimal($item->qty) }} {{ $satuanDasar }})</div>@endif</td>
                    <td></td>
                </tr>
            @empty
                <tr><td colspan="6" class="tengah">PO ini belum punya bahan.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="utuh">
        <table style="margin-top: 10px;">
            <tr>
                <td class="tebal" style="width: 18%;">Total Item</td>
                <td>: {{ $po->items->count() }} produk</td>
            </tr>
        </table>

        <div style="border: 1px solid #9CA3AF; padding: 5px; margin-top: 8px; height: 60px;">
            <div class="tebal">Catatan</div>
        </div>

        <table class="ttd" style="margin-top: 18px;">
            <tr>
                <td style="width: 35%;">Disiapkan Oleh<br><span class="tebal">Purchasing</span></td>
                <td></td>
                <td style="width: 35%;">Dikonfirmasi Oleh<br><span class="tebal">Supplier</span></td>
            </tr>
            <tr><td class="ruang"></td><td></td><td></td></tr>
            <tr>
                <td class="tebal">{{ auth()->user()->name }}</td>
                <td></td>
                <td>( ........................ )</td>
            </tr>
        </table>

        <div class="kecil tengah" style="margin-top: 14px;">Dicetak pada {{ now()->format('d/m/Y H:i') }} WIB — Supply Chain Heaven Scent</div>
    </div>
@endsection
