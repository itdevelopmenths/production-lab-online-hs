@extends('pdf.layout')

@section('judul', $po->no_po)

@section('isi')
    @php
        $perusahaan = config('dokumen.perusahaan');
        $supplier = $po->supplier;
        $gudang = $po->gudang;
        $upGudang = implode(' / ', array_filter([$gudang?->pic_nama, $gudang?->pic_telepon]));
        $rupiah = fn ($nilai) => number_format((float) $nilai, 0, ',', '.');
        // Qty dan harga satuan: sampai 2 desimal, nol di belakang koma dibuang.
        $desimal = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',');
        // Baris selain Subtotal dan Grand Total hanya dicetak bila nilainya tidak nol.
        $biaya = array_filter([
            'Diskon' => -abs((float) $po->diskon_total),
            'PPN' => (float) $po->ppn_nominal,
            'Ongkos Kirim' => (float) $po->ongkos_kirim,
            'Adjustment' => (float) $po->adjustment,
        ], fn (float $nilai) => abs($nilai) >= 0.005);
    @endphp

    <div class="judul-dokumen">PURCHASE ORDER (PO)</div>

    <table style="margin-bottom: 12px;">
        <tr>
            <td style="width: 52%;">
                <div class="tebal">{{ $perusahaan['nama'] }}</div>
                <div>{{ $perusahaan['alamat'] }}</div>
                <div style="margin-top: 4px;">Telp: {{ $perusahaan['telepon'] }}</div>
            </td>
            <td style="width: 4%;"></td>
            <td>
                <table>
                    <tr><td class="tebal" style="width: 108px; white-space: nowrap;">No. PO</td><td>: {{ $po->no_po }}</td></tr>
                    <tr><td class="tebal" style="white-space: nowrap;">Tanggal PO</td><td>: {{ $po->tanggal?->locale('id')->translatedFormat('d F Y') ?? '-' }}</td></tr>
                    <tr><td class="tebal" style="white-space: nowrap;">No. Ref PR / Quote</td><td>: {{ $po->no_referensi_supplier ?: '-' }}</td></tr>
                    <tr><td class="tebal" style="white-space: nowrap;">Term of Payment</td><td>: {{ $po->labelTermOfPayment() }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 12px;">
        <tr>
            <td style="width: 48%;">
                <div class="blok-judul">KEPADA (VENDOR):</div>
                <div class="blok-isi">
                    <div class="tebal">{{ $supplier?->nama ?? '-' }}</div>
                    @if($supplier?->kontak)
                        <div>UP: {{ $supplier->kontak }}</div>
                    @endif
                    @if($supplier?->alamat)
                        <div>Alamat: {{ $supplier->alamat }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%;">
                <div class="blok-judul">ALAMAT PENGIRIMAN (SHIP TO):</div>
                <div class="blok-isi">
                    <div class="tebal">{{ $gudang?->nama ?? '-' }}</div>
                    @if($upGudang !== '')
                        <div>UP: {{ $upGudang }}</div>
                    @endif
                    @if($gudang?->alamat)
                        <div>Alamat: {{ $gudang->alamat }}</div>
                    @endif
                    @if($gudang?->jam_bongkar)
                        <div style="margin-top: 4px;">Jam Operasional Bongkar: {{ $gudang->jam_bongkar }}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th style="width: 22px;">No</th>
                <th style="width: 68px;">Kode SKU</th>
                <th>Deskripsi &amp; Spesifikasi Barang</th>
                <th style="width: 44px;">Qty</th>
                <th style="width: 42px;">Satuan</th>
                <th style="width: 70px;">Harga Satuan (Rp)</th>
                <th style="width: 78px;">Total Harga (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($po->items as $item)
                <tr>
                    <td class="tengah">{{ $loop->iteration }}</td>
                    <td>{{ $item->produk?->sku ?? '-' }}</td>
                    <td class="nama">{{ $item->produk?->nama ?? '-' }}</td>
                    <td class="angka">{{ $desimal($item->qtyBeli()) }}</td>
                    <td class="tengah">{{ $item->satuanBeliLabel() }}</td>
                    <td class="angka">{{ $desimal($item->hargaSatuanBeli()) }}</td>
                    <td class="angka">{{ $rupiah($item->harga_total) }}</td>
                </tr>
            @endforeach
            {{-- Template menyediakan minimal lima baris. --}}
            @for($i = $po->items->count(); $i < 5; $i++)
                <tr>
                    <td style="height: 14px;"></td><td></td><td></td><td></td><td></td><td></td><td></td>
                </tr>
            @endfor
        </tbody>
    </table>

    <div class="utuh">
        <table style="margin-top: 6px;">
            <tr>
                <td style="width: 56%; padding-right: 10px;">
                    <div class="tebal" style="margin-bottom: 4px;">Syarat &amp; Ketentuan:</div>
                    @foreach(config('dokumen.po_syarat') as $syarat)
                        <div style="font-style: italic; color: #374151; margin-bottom: 3px;">{{ $syarat }}</div>
                    @endforeach
                </td>
                <td>
                    <table>
                        <tr>
                            <td class="kanan tebal" style="padding: 3px 6px;">Subtotal (DPP)</td>
                            <td class="angka tebal" style="padding: 3px 5px; width: 90px;">{{ $rupiah($po->subtotal_produk) }}</td>
                        </tr>
                        @foreach($biaya as $label => $nilai)
                            <tr>
                                <td class="kanan tebal" style="padding: 3px 6px;">{{ $label }}</td>
                                <td class="angka tebal" style="padding: 3px 5px;">{{ $nilai < 0 ? '-' : '' }}{{ $rupiah(abs($nilai)) }}</td>
                            </tr>
                        @endforeach
                        <tr style="background: #E5E7EB;">
                            <td class="kanan tebal" style="padding: 4px 6px;">GRAND TOTAL</td>
                            <td class="angka tebal" style="padding: 4px 5px; border-top: 1px solid #1F3864; border-bottom: 2px solid #1F3864;">{{ $rupiah($po->grand_total) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="ttd" style="margin-top: 22px;">
            <tr>
                <td style="width: 35%;">Dibuat Oleh,<br><span class="tebal">Purchasing</span></td>
                <td></td>
                <td style="width: 35%;">Disetujui Oleh,<br><span class="tebal">Manager Supply Chain</span></td>
            </tr>
            <tr><td class="ruang"></td><td></td><td></td></tr>
            <tr>
                <td class="tebal">{{ $po->creator?->name }}</td>
                <td></td>
                <td class="tebal">{{ $po->approvalSelesai()?->picUser?->name }}</td>
            </tr>
        </table>
    </div>
@endsection
