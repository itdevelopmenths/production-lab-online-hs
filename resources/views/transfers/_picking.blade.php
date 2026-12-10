@php
    $angka = fn ($qty) => \App\Helpers\NumberHelper::formatQty((float) $qty);
    $isian = 'rounded-[6px] border border-border bg-white dark:bg-gray-900 px-2.5 py-1.5 text-xs';
    $labelStatus = $picking ? \App\Models\PickingList::STATUS[$picking->status] : 'Belum dibuat';
@endphp

<x-card variant="elevated" title="Picking List {{ $picking?->no_picking }}" subtitle="Status: {{ $labelStatus }}{{ $picking?->pic ? ' · PIC: '.$picking->pic->name : '' }}" :noPadding="true">
    @if(! $picking)
        <div class="p-4 flex flex-wrap items-center gap-3 text-xs">
            <span class="text-muted-foreground">Transfer ini belum punya Picking List, sehingga belum bisa dikirim.</span>
            @if($bolehKelolaPicking)
                <form method="POST" action="{{ route('transfers.picking.buat', $transfer) }}">
                    @csrf
                    <x-button type="submit" variant="primary" size="sm">Buat Picking List</x-button>
                </form>
            @endif
        </div>
    @else
        @if($bolehCetakPicking)
            <div class="px-4 py-3 flex flex-wrap items-center gap-3 border-b border-border text-xs">
                <x-button href="{{ route('transfers.picking.cetak', $transfer) }}" variant="outline" size="sm" target="_blank">Cetak Picking List</x-button>
                @if($picking->jumlah_cetak > 0)
                    <span class="text-muted-foreground">Sudah dicetak {{ $picking->jumlah_cetak }} kali, terakhir {{ $picking->dicetak_pada->format('d/m/Y H:i') }}.</span>
                @endif
            </div>
        @endif
        <div tabindex="0" role="region" aria-label="Picking List" class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border text-left text-[13px] text-muted-foreground">
                        <th class="px-4 py-3">Barang</th>
                        <th class="px-4 py-3">Lokasi</th>
                        <th class="px-4 py-3">Tanggal FIFO</th>
                        <th class="px-4 py-3 text-right">Rekomendasi</th>
                        <th class="px-4 py-3 text-right">Qty Ambil</th>
                        <th class="px-4 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach($rincianPicking as $rincian)
                        @php($item = $rincian['item'])
                        <tr class="bg-muted/40">
                            <td class="px-4 py-2" colspan="6">
                                <span class="font-medium">{{ $item->produk?->sku }} · {{ $item->produk?->nama }}</span>
                                <span class="ml-2 text-xs text-muted-foreground">Diminta {{ $angka($item->qty_diminta ?? $item->qty_dikirim) }}, diambil {{ $angka($item->qty_dikirim) }} {{ $item->produk?->satuan }}</span>
                                <x-badge :variant="$rincian['cukup'] ? 'success' : 'warning'" :pill="true">{{ $rincian['cukup'] ? 'Cukup' : 'Tidak Cukup' }}</x-badge>
                            </td>
                        </tr>
                        @foreach($rincian['baris'] as $baris)
                            <tr>
                                <td class="px-4 py-2 text-xs text-muted-foreground">{{ $baris->metode === 'non_fifo' ? 'NON FIFO' : 'FIFO' }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $baris->lokasi?->kode }}</td>
                                <td class="px-4 py-2 tabular-nums">{{ $baris->tanggal_fifo->format('d/m/Y') }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $angka($baris->qty_rekomendasi) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    @if($ubahPicking)
                                        <input form="form-qty-picking" type="number" min="0" step="1" max="{{ (int) $baris->qty_rekomendasi }}" name="qty[{{ $baris->id }}]" value="{{ (int) $baris->qty_ambil }}" class="{{ $isian }} w-24 text-right" aria-label="Qty ambil {{ $item->produk?->sku }} di {{ $baris->lokasi?->kode }}">
                                    @else
                                        {{ $angka($baris->qty_ambil) }}
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-xs">
                                    @if($baris->alasan_override)
                                        <span class="block">{{ $baris->alasan_override }}</span>
                                    @endif
                                    @if($baris->alasan_qty)
                                        <span class="block">{{ $baris->alasan_qty }}</span>
                                    @endif
                                    @if($baris->qty_ambil < $baris->qty_rekomendasi)
                                        <span class="block text-amber-700 dark:text-amber-400">Koreksi lewat Mutasi Manual bila fisiknya memang kurang.</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @if($ubahPicking)
                            <tr>
                                <td class="px-4 py-2" colspan="6">
                                    @php($dibuka = old('_modal') === 'nonfifo-'.$item->id)
                                    <div x-data="{ buka: @js($dibuka) }" class="flex flex-wrap items-center gap-3">
                                        @if($lotPilihan->has($item->id))
                                            <button type="button" class="text-xs font-medium underline underline-offset-4" @click="buka = true">Pilih lot sendiri (NON FIFO)</button>
                                        @endif
                                        <form method="POST" action="{{ route('transfers.picking.item', [$transfer, $item]) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="metode" value="fifo">
                                            <button type="submit" class="text-xs font-medium underline underline-offset-4">Hitung ulang FIFO</button>
                                        </form>
                                        @if($lotPilihan->has($item->id))
                                        <form method="POST" action="{{ route('transfers.picking.item', [$transfer, $item]) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="metode" value="non_fifo">
                                            <input type="hidden" name="_modal" value="nonfifo-{{ $item->id }}">
                                            <x-modal name="buka" title="NON FIFO: {{ $item->produk?->sku }}" maxWidth="lg">
                                                @if($dibuka)
                                                    @include('partials.modal-error')
                                                @endif
                                                <p class="text-xs text-muted-foreground">Diminta {{ $angka($item->qty_diminta ?? $item->qty_dikirim) }}. Isi qty pada lot yang diambil.</p>
                                                @forelse($lotPilihan[$item->id] as $lot)
                                                    <label class="flex items-center justify-between gap-3 text-xs">
                                                        <span><span class="font-mono">{{ $lot['kode'] }}</span> · {{ $lot['tanggal_fifo'] }} · tersedia {{ $angka($lot['bebas']) }}</span>
                                                        <input type="number" min="0" step="1" max="{{ (int) $lot['bebas'] }}" name="ambil[{{ $lot['id'] }}]" value="{{ $dibuka ? old('ambil.'.$lot['id']) : ($lot['dipilih'] ? (int) $lot['dipilih'] : '') }}" class="{{ $isian }} w-24 text-right">
                                                    </label>
                                                @empty
                                                    <p class="text-xs">Tidak ada lot tersedia.</p>
                                                @endforelse
                                                <input type="text" name="alasan" maxlength="255" required placeholder="Alasan (wajib)" value="{{ $dibuka ? old('alasan') : '' }}" class="{{ $isian }}">
                                                <x-slot:footer>
                                                    <x-button type="button" variant="secondary" size="sm" @click="buka = false">Batal</x-button>
                                                    <x-button type="submit" variant="primary" size="sm">Simpan</x-button>
                                                </x-slot:footer>
                                            </x-modal>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($ubahPicking)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4">
                <form id="form-qty-picking" method="POST" action="{{ route('transfers.picking.qty', $transfer) }}" class="flex flex-wrap items-center gap-2">
                    @csrf @method('PUT')
                    <input type="text" name="alasan" maxlength="255" placeholder="Alasan bila qty dikurangi" class="{{ $isian }} w-56" aria-label="Alasan perubahan qty">
                    <x-button type="submit" variant="secondary" size="sm">Simpan Qty</x-button>
                </form>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('transfers.picking.pic', $transfer) }}" class="flex items-center gap-2">
                        @csrf @method('PUT')
                        <select name="pic_user_id" class="{{ $isian }}" aria-label="PIC pengambilan">
                            <option value="">— PIC —</option>
                            @foreach($calonPic as $orang)
                                <option value="{{ $orang->id }}" @selected($picking->pic_user_id === $orang->id)>{{ $orang->name }}</option>
                            @endforeach
                        </select>
                        <x-button type="submit" variant="secondary" size="sm">Simpan PIC</x-button>
                    </form>

                    @if($picking->status === 'draft')
                        <form method="POST" action="{{ route('transfers.picking.siap-ambil', $transfer) }}">
                            @csrf
                            <x-button type="submit" variant="primary" size="sm">Tandai Siap Ambil</x-button>
                        </form>
                    @endif
                </div>
            </div>

            @push('scripts')
            <script>
                // Mengirim form lain memuat ulang halaman dan membuang qty yang belum disimpan.
                document.addEventListener('submit', function (event) {
                    if (event.target.id === 'form-qty-picking' || event.target.action.endsWith('/cancel')) return;

                    const belum = [...document.querySelectorAll('input[form="form-qty-picking"]')].some(input => input.value !== input.defaultValue);
                    if (belum) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        alert('Qty ambil sudah diubah tetapi belum disimpan. Klik Simpan Qty dulu.');
                    }
                }, true);
            </script>
            @endpush
        @endif
    @endif
</x-card>
