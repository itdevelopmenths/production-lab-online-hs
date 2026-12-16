{{-- Ringkasan nilai PO (create, edit, analisa). PO impor: angka utama mata uang PO, Rupiah sebagai keterangan. --}}
<div class="space-y-3 text-xs">
    <div class="flex justify-between items-start text-muted-foreground">
        <span>Subtotal Bahan (Kotor):</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium text-foreground" x-text="ringkas(subtotalProduk(), subtotalValas())"></span>
            <span class="block text-[10px] tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(subtotalProduk())"></span>
        </span>
    </div>
    <div class="flex justify-between items-start text-destructive">
        <span>Total Diskon:</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium" x-text="ringkas(totalDiskon(), diskonValas, '- ')"></span>
            <span class="block text-[10px] text-muted-foreground tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(totalDiskon())"></span>
        </span>
    </div>
    <div class="flex justify-between items-start text-muted-foreground">
        <span>Total PPN:</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium text-foreground" x-text="ringkas(totalPpn(), ppnValas, '+ ')"></span>
            <span class="block text-[10px] tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(totalPpn())"></span>
        </span>
    </div>
    <div class="flex justify-between items-start text-muted-foreground">
        <span>Total Ongkos Kirim:</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium text-foreground" x-text="ringkas(totalOngkir(), ongkirValas, '+ ')"></span>
            <span class="block text-[10px] tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(totalOngkir())"></span>
        </span>
    </div>
    <div class="flex justify-between items-start" :class="totalAdj() < 0 ? 'text-destructive' : 'text-muted-foreground'">
        <span>Total Adjustment:</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium" :class="totalAdj() < 0 ? 'text-destructive' : 'text-foreground'" x-text="ringkas(totalAdj(), adjValas, totalAdj() < 0 ? '- ' : '+ ')"></span>
            <span class="block text-[10px] text-muted-foreground tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(Math.abs(totalAdj()))"></span>
        </span>
    </div>
    <div class="pt-3 border-t border-border flex justify-between items-start text-sm">
        <span class="font-medium text-foreground">Grand Total Tagihan:</span>
        <span class="text-right">
            <span class="block tabular-nums font-medium text-foreground text-lg" x-text="ringkas(grandTotal(), grandTotalValas())"></span>
            <span class="block text-[11px] text-muted-foreground tabular-nums" x-show="isImpor()" x-cloak x-text="'Rp ' + formatThousand(grandTotal())"></span>
        </span>
    </div>
</div>
