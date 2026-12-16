{{-- Biaya global PO impor, diisi dalam mata uang PO. Nilai Rupiah (untuk HPP) dihitung dari kurs. --}}
<div x-effect="sinkronBiayaImpor()">
    <div x-show="isImpor()" x-cloak class="space-y-4">
        @foreach([
            ['label' => 'Diskon Global PO', 'name' => 'diskon_valas', 'model' => 'diskonValas', 'rupiah' => 'headerDiskon', 'mode' => 'headerDiskonMode', 'persen' => 'headerDiskonVal'],
            ['label' => 'PPN Global PO', 'name' => 'ppn_valas', 'model' => 'ppnValas', 'rupiah' => 'headerPpn', 'mode' => 'headerPpnMode', 'persen' => 'headerPpnVal'],
            ['label' => 'Ongkos Kirim Global', 'name' => 'ongkir_valas', 'model' => 'ongkirValas', 'rupiah' => 'headerOngkir'],
            ['label' => 'Adjustment / Pembulatan', 'name' => 'adjustment_valas', 'model' => 'adjValas', 'rupiah' => 'headerAdj', 'negatif' => true],
        ] as $biaya)
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-4">
                <div class="min-w-0">
                    <label class="text-xs text-foreground font-medium" for="{{ $biaya['name'] }}">{{ $biaya['label'] }}</label>
                    <div class="text-[10px] text-muted-foreground tabular-nums" x-show="{{ $biaya['rupiah'] }} !== 0" x-text="'= Rp ' + Math.round({{ $biaya['rupiah'] }}).toLocaleString('id-ID')"></div>
                </div>
                <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                    @isset($biaya['mode'])
                        <div class="inline-flex p-0.5 rounded-lg bg-muted border border-border shrink-0 select-none" role="group" aria-label="Mode {{ $biaya['label'] }}">
                            @foreach(['nominal' => '', 'persen' => '%'] as $mode => $teks)
                                <button type="button" @click="{{ $biaya['mode'] }} = '{{ $mode }}'"
                                    class="px-2.5 py-1 text-xs font-medium transition cursor-pointer rounded-[6px]"
                                    :class="{{ $biaya['mode'] }} === '{{ $mode }}' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'" @if($mode === 'nominal') x-text="simbol()" @endif>{{ $teks }}</button>
                            @endforeach
                        </div>
                    @endisset
                    <div class="relative w-36 sm:w-40">
                        <input type="hidden" name="{{ $biaya['name'] }}" :value="{{ $biaya['model'] }}" :disabled="!isImpor()">
                        @isset($biaya['mode'])
                            <input type="number" min="0" max="100" step="any" x-model="{{ $biaya['persen'] }}" x-show="{{ $biaya['mode'] }} === 'persen'" @keydown.enter.prevent placeholder="0" aria-label="{{ $biaya['label'] }} (%)"
                                class="w-full text-right text-xs py-1.5 px-2.5 border border-input bg-background tabular-nums font-medium text-foreground focus:border-ring focus:ring-1 focus:ring-ring rounded-[6px]" />
                        @endisset
                        <div class="relative" @isset($biaya['mode']) x-show="{{ $biaya['mode'] }} !== 'persen'" @endisset>
                            <span class="absolute left-2.5 top-1.5 text-xs text-muted-foreground pointer-events-none" x-text="simbol()"></span>
                            <input type="number" id="{{ $biaya['name'] }}" step="0.01" @empty($biaya['negatif']) min="0" @endempty x-model="{{ $biaya['model'] }}" @keydown.enter.prevent placeholder="0.00"
                                class="w-full text-right text-xs py-1.5 pl-6 pr-2.5 border border-input bg-background tabular-nums font-medium text-foreground focus:border-ring focus:ring-1 focus:ring-ring rounded-[6px]" />
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
        <div class="flex justify-between text-xs border-t border-border pt-3">
            <span class="text-muted-foreground">Total PO (<span x-text="mataUang"></span>)</span>
            <span class="tabular-nums font-medium text-foreground" x-text="uangValas(grandTotalValas())"></span>
        </div>
    </div>
</div>
