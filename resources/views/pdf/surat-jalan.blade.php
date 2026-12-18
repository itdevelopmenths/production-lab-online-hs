@extends('pdf.layout')

@section('judul', 'Surat Jalan '.$transfer->no_transfer)

@section('isi')
    @php($pengirim = $transfer->sender?->name ?? $transfer->creator?->name)
    {{-- Barang tanpa stok rak (qty 0) tidak ikut dikirim. --}}
    @php($barang = $transfer->items->filter(fn ($item) => (float) $item->qty_dikirim > 0)->values())

    <div class="judul-dokumen">SURAT JALAN</div>

    <table style="margin-bottom: 10px;">
        <tr>
            <td>
                @if($transfer->stockRequest)
                    Ref Request: {{ $transfer->stockRequest->no_request }}
                @endif
            </td>
            <td style="width: 45%;">
                <table>
                    <tr><td class="tebal" style="width: 90px;">No. Transfer</td><td>: {{ $transfer->no_transfer }}</td></tr>
                    <tr><td class="tebal">Tanggal</td><td>: {{ $transfer->tanggal_transfer ? $transfer->tanggal_transfer->format('d/m/Y') : now()->format('d/m/Y') }}</td></tr>
                    <tr><td class="tebal">Status</td><td>: {{ strtoupper($transfer->status) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 10px;">
        <tr>
            @foreach(['DARI (GUDANG ASAL)' => $transfer->gudangAsal, 'KE (GUDANG TUJUAN)' => $transfer->gudangTujuan] as $judulBlok => $gudang)
                <td style="width: 48%;">
                    <div class="blok-judul">{{ $judulBlok }}</div>
                    <div class="blok-isi">
                        <div class="tebal">{{ $gudang?->nama ?? '—' }}</div>
                        <div>{{ ucwords(str_replace('_', ' ', (string) $gudang?->tipe)) }} ({{ $gudang?->kode }})</div>
                        @if($gudang?->alamat)
                            <div>Alamat: {!! nl2br(e($gudang->alamat)) !!}</div>
                        @endif
                    </div>
                </td>
                @if($loop->first)
                    <td style="width: 4%;"></td>
                @endif
            @endforeach
        </tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th style="width: 24px;">NO</th>
                <th style="width: 70px;">KODE</th>
                <th>NAMA BARANG</th>
                <th style="width: 48px;">SATUAN</th>
                <th style="width: 68px;">QTY DIKIRIM</th>
                <th style="width: 120px;">KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @forelse($barang as $item)
                <tr>
                    <td class="tengah">{{ $loop->iteration }}</td>
                    <td>{{ strtoupper($item->produk?->sku ?? '—') }}</td>
                    <td class="nama">{{ $item->produk?->nama ?? '—' }}</td>
                    <td class="tengah">{{ $item->produk?->satuan ?? 'unit' }}</td>
                    <td class="angka">{{ \App\Helpers\NumberHelper::formatQty((float) $item->qty_dikirim) }}</td>
                    <td>
                        @if(($item->qty_rusak ?? 0) > 0)
                            <div class="tebal">Rusak: {{ \App\Helpers\NumberHelper::formatQty($item->qty_rusak) }} ({{ $item->keterangan_rusak }})</div>
                            @if($item->keterangan)
                                <div class="kecil">{{ $item->keterangan }}</div>
                            @endif
                        @else
                            {{ $item->keterangan ?: '—' }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="tengah">Tidak ada barang dalam dokumen transfer ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="utuh">
        <table style="margin-top: 10px;">
            <tr>
                <td class="tebal" style="width: 18%;">Total Item</td>
                <td style="width: 32%;">: {{ $barang->count() }} produk</td>
                <td class="tebal" style="width: 18%;">Dibuat Oleh</td>
                <td>: {{ $transfer->creator?->name ?? 'Logistik' }}</td>
            </tr>
            <tr>
                <td class="tebal">Dikirim Oleh</td>
                <td>: {{ $pengirim ?? 'Staff Gudang' }}</td>
                <td class="tebal">Waktu Kirim</td>
                <td>: {{ $transfer->waktu_dikirim ? $transfer->waktu_dikirim->format('d/m/Y H:i') : ($transfer->tanggal_transfer ? $transfer->tanggal_transfer->format('d/m/Y') : '—') }}</td>
            </tr>
        </table>

        <div style="border: 1px solid #9CA3AF; padding: 5px; margin-top: 8px;">
            <div class="tebal">Catatan / Instruksi</div>
            <div>{{ $transfer->catatan ?: '—' }}</div>
        </div>

        <table class="ttd" style="margin-top: 18px;">
            <tr>
                <td style="width: 33%;">Pengirim<br><span class="tebal">Gudang Asal</span></td>
                <td style="width: 34%;">Driver /<br><span class="tebal">Ekspedisi</span></td>
                <td style="width: 33%;">Penerima<br><span class="tebal">Gudang Tujuan</span></td>
            </tr>
            <tr><td class="ruang"></td><td></td><td></td></tr>
            <tr>
                <td class="tebal">{{ $pengirim ?? 'Staff Pengirim' }}</td>
                <td>( ........................ )</td>
                <td class="tebal">{{ $transfer->receiver?->name ?? 'Staff Penerima' }}</td>
            </tr>
        </table>

        <div class="kecil tengah" style="margin-top: 14px;">Dicetak pada {{ now()->format('d/m/Y H:i') }} WIB — Supply Chain Heaven Scent</div>
    </div>
@endsection
