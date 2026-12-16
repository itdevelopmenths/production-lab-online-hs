{{-- Nominal termin PO impor (mata uang PO); Rupiahnya dihitung server dengan kurs PO. --}}
<input type="number" min="0.01" step="0.01" inputmode="decimal" :name="`termins[${idx}][nominal_valas]`" x-model="tm.valas" x-show="isImpor()" x-cloak :required="skemaBayar === 'termin' && isImpor()" :disabled="skemaBayar !== 'termin' || !isImpor()" placeholder="0.00"
    class="w-full text-right tabular-nums text-xs py-2 px-2.5 border border-input bg-background focus:border-ring focus:ring-1 focus:ring-ring font-medium text-foreground rounded-[6px]">
