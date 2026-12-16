<div x-effect="terapkanValas(row)">
    <div x-show="isImpor()" x-cloak class="mt-1.5">
        <label class="block text-[10px] text-muted-foreground text-right">Harga USD / <span x-text="row.satuan_beli || 'satuan'"></span></label>
        <input type="number" min="0" step="0.0001" :name="`items[${i}][harga_satuan_valas]`" x-model="row.valas" :disabled="!isImpor()" :required="isImpor()" placeholder="0.00"
            class="w-full border border-input bg-background text-xs py-1.5 px-2.5 tabular-nums text-right text-foreground focus:border-ring focus:ring-1 focus:ring-ring rounded-[6px]" />
        <div x-show="valasAktif(row)" class="text-[10px] text-muted-foreground text-right tabular-nums mt-0.5" x-text="'Total: $' + totalValas(row).toLocaleString('en-US', { minimumFractionDigits: 2 })"></div>
    </div>
</div>
