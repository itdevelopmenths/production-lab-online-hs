{{-- Input kurs per pembayaran PO impor. Dipakai di dalam x-data="payForm(...)" --}}
<div class="rounded-xl border border-border bg-card p-3.5 space-y-2">
    <label for="{{ $idKurs }}" class="block text-xs font-medium text-foreground">Kurs Bayar (Rp / {{ $po->mataUang()->value }})</label>
    <div class="relative flex items-center rounded-lg border border-input bg-background focus-within:border-ring focus-within:ring-1 focus-within:ring-ring transition">
        <span class="pl-3 pr-2.5 py-2 text-xs font-medium text-muted-foreground border-r border-border select-none">Rp</span>
        <input id="{{ $idKurs }}" type="number" name="kurs_valas" min="0.01" step="any" inputmode="decimal"
            value="{{ $kursAwal }}" x-model.number="kurs"
            aria-describedby="{{ $idKurs }}_bantuan"
            class="w-full bg-transparent border-0 text-sm font-medium tabular-nums text-foreground px-3 py-2 outline-none focus:ring-0 text-right" required>
    </div>
    <p id="{{ $idKurs }}_bantuan" class="text-[11px] text-muted-foreground leading-tight">Kurs saat transfer. Dicatat per pembayaran.</p>
    <div class="text-[11px] tabular-nums space-y-0.5" x-show="kurs > 0">
        <div class="flex justify-between"><span class="text-muted-foreground">Rupiah aktual</span><span class="font-medium text-foreground" x-text="'Rp ' + formatRp(rupiahAktual)"></span></div>
        <div class="flex justify-between"><span class="text-muted-foreground">Selisih vs kurs PO (Rp {{ $kursPoLabel }})</span><span class="font-medium" :class="selisihKurs > 0 ? 'text-destructive' : 'text-foreground'" x-text="(selisihKurs > 0 ? '+' : (selisihKurs < 0 ? '-' : '')) + 'Rp ' + formatRp(Math.abs(selisihKurs))"></span></div>
    </div>
</div>
