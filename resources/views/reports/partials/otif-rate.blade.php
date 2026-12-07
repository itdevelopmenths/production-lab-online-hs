{{-- Rate OTIF: "66,7% (2/3)", atau "—" bila tidak ada PO yang bisa dinilai. Butuh $nilai. --}}
<span class="font-semibold text-foreground">{{ $nilai['rate'] === null ? '—' : str_replace('.', ',', (string) $nilai['rate']).'%' }}</span>
@if($nilai['rate'] !== null)
    <span class="font-normal text-muted-foreground">({{ $nilai['memenuhi'] }}/{{ $nilai['dinilai'] }})</span>
@endif
