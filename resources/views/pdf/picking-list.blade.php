@extends('pdf.layout')

@section('judul', 'Picking List '.$picking->no_picking)

@section('isi')
    <div class="judul-dokumen">PICKING LIST</div>

    <table style="margin-bottom: 10px;">
        <tr>
            <td style="width: 55%;">
                <table>
                    <tr><td class="tebal" style="width: 90px;">No. PL</td><td>: {{ $picking->no_picking }}</td></tr>
                    <tr><td class="tebal">Tanggal</td><td>: {{ $picking->created_at->format('d/m/Y') }}</td></tr>
                    <tr><td class="tebal">PIC</td><td>: {{ $picking->pic?->name ?? '-' }}</td></tr>
                </table>
            </td>
            <td>
                <table>
                    <tr><td class="tebal" style="width: 90px;">No. Request</td><td>: {{ $picking->stockRequest?->no_request ?? '-' }}</td></tr>
                    <tr><td class="tebal">No. Transfer</td><td>: {{ $picking->transfer->no_transfer }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th style="width: 20px;">NO</th>
                <th style="width: 62px;">KODE BARANG</th>
                <th>NAMA BARANG</th>
                <th style="width: 56px;">TANGGAL FIFO</th>
                <th style="width: 86px;">LOKASI</th>
                <th style="width: 48px;">QTY AMBIL</th>
                <th style="width: 40px;">SATUAN</th>
                <th style="width: 66px;">NOMOR PO</th>
                <th style="width: 46px;">PARAF</th>
            </tr>
        </thead>
        <tbody>
            {{-- Baris rak (urut lokasi) lalu barang yang tidak dicatat di rak. --}}
            @foreach($baris->concat($nonRak) as $ini)
                <tr>
                    <td class="tengah">{{ $loop->iteration }}</td>
                    <td>{{ $ini['sku'] }}</td>
                    <td class="nama">{{ $ini['nama'] }}</td>
                    <td class="tengah">{{ $ini['tanggal_fifo'] ?? '-' }}</td>
                    <td class="tebal" style="white-space: nowrap;">{{ $ini['kode_lokasi'] ?? '-' }}</td>
                    <td class="angka">{{ \App\Helpers\NumberHelper::formatQty($ini['qty']) }}</td>
                    <td class="tengah">{{ $ini['satuan'] }}</td>
                    <td>{{ $ini['no_po'] ?? '-' }}</td>
                    <td></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($tidakTersedia->isNotEmpty())
        <div style="border: 1px solid #9CA3AF; padding: 5px; margin-top: 8px;">
            <div class="tebal">Tidak tersedia</div>
            @foreach($tidakTersedia as $ini)
                <div>{{ $ini['sku'] }} — {{ $ini['nama'] }}</div>
            @endforeach
        </div>
    @endif

    <div class="utuh">
        <table class="ttd" style="margin-top: 18px;">
            <tr>
                <td style="width: 50%;">Diambil oleh (PIC)</td>
                <td style="width: 50%;">Diperiksa oleh</td>
            </tr>
            <tr><td class="ruang"></td><td></td></tr>
            <tr>
                <td class="tebal">{{ $picking->pic?->name ?? '( ........................ )' }}</td>
                <td>( ........................ )</td>
            </tr>
        </table>

        <div class="kecil tengah" style="margin-top: 14px;">Dicetak pada {{ now()->format('d/m/Y H:i') }} WIB — Supply Chain Heaven Scent</div>
    </div>
@endsection
