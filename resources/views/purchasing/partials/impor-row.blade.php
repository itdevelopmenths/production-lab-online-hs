{{-- Total harga baris PO impor dalam mata uang PO. Rupiahnya (untuk HPP) dihitung dari kurs. --}}
<div x-effect="terapkanValas(row)">
    <div x-show="isImpor()" x-cloak>
        <div class="relative">
            <span class="absolute left-2.5 top-2 text-xs text-muted-foreground pointer-events-none" x-text="simbol()"></span>
            <input type="number" min="0" step="0.01" inputmode="decimal" :name="`items[${i}][harga_total_valas]`" x-model="row.valas" :disabled="!isImpor()" :required="isImpor()" :aria-label="'Total harga ' + mataUang" placeholder="0.00"
                class="w-full border border-input bg-background text-xs py-2 pl-7 pr-2.5 tabular-nums text-right text-foreground focus:border-ring focus:ring-1 focus:ring-ring shadow-xs font-medium rounded-[6px]" />
        </div>
        <div x-show="row.harga > 0" class="text-[10px] text-muted-foreground text-right tabular-nums mt-0.5" x-text="'= Rp ' + formatThousand(row.harga)"></div>
    </div>
</div>
