@php
    $judul = $jenis === 'permintaan' ? 'RINCIAN PERMINTAAN BAHAN' : 'RINCIAN PEMESANAN BAHAN';

    if ($jenis === 'permintaan') {
        $keterangan = 'Bukan PO resmi, menunggu konfirmasi';
    } else {
        $keterangan = $approval?->picUser && $approval->waktu_selesai
            ? 'Disetujui '.$approval->picUser->name.', '.$approval->waktu_selesai->format('d/m/Y')
            : 'Disetujui Manager';
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rincian Bahan - {{ $po->no_po }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f8fafc;
            color: #0f172a;
        }
        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }
        .print-page {
            background-color: #ffffff;
            color: #101828;
        }
        ::selection {
            background-color: #101828;
            color: #ffffff;
        }
        @media print {
            html {
                background-color: #ffffff !important;
            }
            body {
                min-height: 0 !important;
                background-color: #ffffff !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print {
                display: none !important;
            }
            .print-page {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }
            thead {
                display: table-header-group;
            }
            tr,
            .tetap-utuh {
                break-inside: avoid;
            }
            @page {
                size: A4 portrait;
                margin: 12mm 15mm 12mm 15mm;
            }
        }
    </style>
</head>
<body class="min-h-screen py-6 px-4 print:p-0">

    <div class="max-w-3xl mx-auto mb-6 flex flex-wrap items-center justify-between gap-3 no-print">
        <x-button :href="route('purchasing.show', $po)" variant="secondary" size="sm">
            <x-slot:icon>
                <svg class="size-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </x-slot:icon>
            Kembali ke Detail PO
        </x-button>

        <x-button onclick="window.print()" variant="primary" size="sm">
            <x-slot:icon>
                <svg class="size-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
            </x-slot:icon>
            Cetak Rincian Bahan
        </x-button>
    </div>

    <div class="max-w-3xl mx-auto bg-white text-gray-900 rounded-[12px] border border-[#e8e8e8] p-5 sm:p-8 print:p-0 shadow-theme-sm print-page">

        <div class="flex flex-col sm:flex-row print:flex-row sm:items-start sm:justify-between gap-3 sm:gap-6 border-b-2 border-gray-900 pb-4 mb-6">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-gray-950 text-balance">{{ $judul }}</h1>
                <p class="text-sm font-medium text-gray-800 mt-1">{{ $keterangan }}</p>
            </div>

            <dl class="shrink-0 sm:text-right print:text-right text-xs text-gray-600 space-y-1">
                <div>
                    <dt class="inline">No. Ref:</dt>
                    <dd class="inline tabular-nums text-base font-medium text-gray-950">{{ $po->no_po }}</dd>
                </div>
                <div>
                    <dt class="inline">Tanggal:</dt>
                    <dd class="inline tabular-nums font-medium text-gray-900">{{ $po->tanggal?->format('d/m/Y') ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div class="mb-6">
            <div class="text-xs text-gray-600">Kepada</div>
            <div class="text-base font-medium text-gray-950">{{ $po->supplier?->nama ?? '—' }}</div>
        </div>

        <div class="mb-6 overflow-x-auto print:overflow-visible border border-gray-300 rounded-sm">
            <table class="w-full text-xs">
                <thead class="bg-gray-100 border-b border-gray-300 text-gray-700 text-[10px] tracking-wider">
                    <tr>
                        <th scope="col" class="py-2.5 px-2 sm:px-3 print:px-3 text-center w-10 border-r border-gray-200 font-medium">NO</th>
                        <th scope="col" class="py-2.5 px-2 sm:px-3 print:px-3 text-left sm:w-32 print:w-32 border-r border-gray-200 font-medium">KODE</th>
                        <th scope="col" class="py-2.5 px-2 sm:px-3 print:px-3 text-left border-r border-gray-200 font-medium">NAMA BAHAN</th>
                        <th scope="col" class="py-2.5 px-2 sm:px-3 print:px-3 text-right sm:w-32 print:w-32 border-r border-gray-200 font-medium">QTY</th>
                        <th scope="col" class="py-2.5 px-2 sm:px-3 print:px-3 text-left w-40 hidden sm:table-cell print:table-cell font-medium">KETERANGAN</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 text-gray-900">
                    @forelse($po->items as $item)
                        <tr>
                            <td class="py-2.5 px-2 sm:px-3 print:px-3 text-center tabular-nums text-gray-600 border-r border-gray-200">{{ $loop->iteration }}</td>
                            <td class="py-2.5 px-2 sm:px-3 print:px-3 tabular-nums break-words border-r border-gray-200">{{ $item->produk?->sku ?? '—' }}</td>
                            <td class="py-2.5 px-2 sm:px-3 print:px-3 font-medium break-words border-r border-gray-200">{{ $item->produk?->nama ?? '—' }}</td>
                            <td class="py-2.5 px-2 sm:px-3 print:px-3 text-right tabular-nums font-medium text-gray-950 border-r border-gray-200">{{ $item->displayQtyPurchased() }}</td>
                            <td class="py-2.5 px-2 sm:px-3 print:px-3 hidden sm:table-cell print:table-cell"></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-4 text-center text-gray-600">PO ini belum punya bahan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="tetap-utuh">
            <div class="border border-gray-300 rounded-sm p-3 h-24 mb-6">
                <div class="text-xs text-gray-600">Catatan</div>
            </div>

            <div class="text-xs text-gray-600">
                Disiapkan oleh <span class="font-medium text-gray-900">{{ auth()->user()->name }}</span>
            </div>

            <div class="mt-8 pt-4 border-t border-gray-200 text-center text-[10px] text-gray-500">
                Dicetak pada {{ now()->format('d/m/Y H:i') }} WIB &mdash; Production Lab Online
            </div>
        </div>
    </div>

</body>
</html>
