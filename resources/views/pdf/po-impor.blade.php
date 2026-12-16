@extends('pdf.layout')

@section('judul', $po->no_po)

@section('isi')
    @php
        $perusahaan = config('dokumen.perusahaan');
        $supplier = $po->supplier;
        $gudang = $po->gudang;
        $upGudang = implode(' / ', array_filter([$gudang?->pic_nama, $gudang?->pic_telepon]));
        $kontak = implode(' / ', array_filter([$supplier?->kontak, $supplier?->email]));
        $qty = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 2, '.', ','), '0'), '.');
        // Harga satuan supplier bisa sampai 4 desimal; minimal selalu 2.
        $mu = $po->mataUang();
        $harga = fn ($nilai) => $mu->simbol().preg_replace('/(\.\d\d\d*?)0+$/', '$1', number_format((float) $nilai, 4, '.', ','));
        $uang = fn ($nilai) => $mu->format((float) $nilai);
        $subtotal = $po->items->sum(fn ($item) => $item->totalValas());
        // Baris biaya hanya dicetak bila nilainya tidak nol; tanpa biaya, tabel persis seperti template.
        $biaya = array_filter([
            'Discount' => -abs((float) $po->diskon_valas),
            'VAT' => (float) $po->ppn_valas,
            'Freight' => (float) $po->ongkir_valas,
            'Adjustment' => (float) $po->adjustment_valas,
        ], fn (float $nilai) => abs($nilai) >= 0.005);
        $total = $subtotal + array_sum($biaya);
    @endphp

    <div class="judul-dokumen">INTERNATIONAL PURCHASE ORDER (IMPORT PO)</div>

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
                    <tr><td class="tebal" style="width: 92px; white-space: nowrap;">PO Number</td><td>: {{ $po->no_po }}</td></tr>
                    <tr><td class="tebal" style="white-space: nowrap;">PO Date</td><td>: {{ $po->tanggal?->locale('en')->translatedFormat('F d, Y') ?? '-' }}</td></tr>
                    <tr><td class="tebal" style="white-space: nowrap;">Payment Terms</td><td>: {{ $po->labelPaymentTerms() }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 12px;">
        <tr>
            <td style="width: 48%;">
                <div class="blok-judul">EXPORTER / SUPPLIER:</div>
                <div class="blok-isi">
                    <div class="tebal">{{ $supplier?->nama ?? '-' }}</div>
                    <div>Address: {!! $supplier?->alamat ? nl2br(e($supplier->alamat)) : '-' !!}</div>
                    <div>Port of Loading (POL): {{ $supplier?->port_of_loading ?: '-' }}</div>
                    <div>Contact / Email: {{ $kontak !== '' ? $kontak : '-' }}</div>
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%;">
                <div class="blok-judul">CONSIGNEE / NOTIFY PARTY:</div>
                <div class="blok-isi">
                    <div class="tebal">{{ $perusahaan['nama'] }}{{ $gudang ? ' - '.$gudang->nama : '' }}</div>
                    @if($upGudang !== '')
                        <div>UP: {{ $upGudang }}</div>
                    @endif
                    @if($gudang?->alamat)
                        <div>Alamat: {!! nl2br(e($gudang->alamat)) !!}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th style="width: 22px;">No</th>
                <th style="width: 68px;">SKU</th>
                <th>Item Description &amp; Technical Specification</th>
                <th style="width: 44px;">Qty</th>
                <th style="width: 42px;">UoM</th>
                <th style="width: 70px;">Unit Price ({{ $mu->value }})</th>
                <th style="width: 78px;">Total Amount ({{ $mu->value }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($po->items as $item)
                <tr>
                    <td class="tengah">{{ $loop->iteration }}</td>
                    <td>{{ $item->produk?->sku ?? '-' }}</td>
                    <td class="nama">{{ $item->produk?->nama ?? '-' }}</td>
                    <td class="angka">{{ $qty($item->qtyBeli()) }}</td>
                    <td class="tengah">{{ $item->satuanBeliLabel() }}</td>
                    <td class="angka">{{ $harga($item->harga_satuan_valas) }}</td>
                    <td class="angka">{{ $uang($item->totalValas()) }}</td>
                </tr>
            @endforeach
            {{-- Template menyediakan minimal empat baris. --}}
            @for($i = $po->items->count(); $i < 4; $i++)
                <tr>
                    <td style="height: 14px;"></td><td></td><td></td><td></td><td></td><td></td><td></td>
                </tr>
            @endfor
            @if($biaya !== [])
                <tr>
                    <td colspan="6" class="kanan tebal">Subtotal</td>
                    <td class="angka tebal">{{ $uang($subtotal) }}</td>
                </tr>
                @foreach($biaya as $label => $nilai)
                    <tr>
                        <td colspan="6" class="kanan tebal">{{ $label }}</td>
                        <td class="angka tebal">{{ $nilai < 0 ? '-' : '' }}{{ $uang(abs($nilai)) }}</td>
                    </tr>
                @endforeach
            @endif
            <tr style="background: #DCE6F1;">
                <td colspan="6" class="kanan tebal">TOTAL AMOUNT ({{ $mu->value }})</td>
                <td class="angka tebal">{{ $uang($total) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="utuh">
        <div class="tebal" style="margin: 8px 0 4px;">REQUIRED SHIPPING DOCUMENTS:</div>
        @foreach(config('dokumen.po_impor_syarat') as $syarat)
            <div style="font-style: italic; color: #374151; margin-bottom: 3px;">{{ $syarat }}</div>
        @endforeach

        <table class="ttd" style="margin-top: 22px;">
            <tr>
                <td style="width: 35%;">Prepared By,<br><span class="tebal">Purchasing</span></td>
                <td></td>
                <td style="width: 35%;">Reviewed By,<br><span class="tebal">Manager Supply Chain</span></td>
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
