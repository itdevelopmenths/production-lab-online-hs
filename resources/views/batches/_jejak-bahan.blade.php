{{-- Bukti opname satu bahan: transfer masuk, asal PO/supplier, barang rusak, dan mutasi Kartu Stok batch. --}}
@php
    $qty = fn ($v) => \App\Helpers\NumberHelper::formatQty($v);
    $tautan = 'font-medium text-text-active underline underline-offset-2 decoration-[#d0d5dd] dark:decoration-gray-600 hover:decoration-current';
    $rusakTerima = (float) $jejak->transfers->sum('qty_rusak');
    $loss = (float) ($opname?->qty_loss ?? 0);
    $kembali = (float) ($opname?->qty_kembali ?? 0);
@endphp
<details class="text-[11px] leading-relaxed py-1">
    <summary class="cursor-pointer py-1.5 text-text-muted hover:text-text-active rounded-[4px] focus-visible:outline-2 focus-visible:outline-current">
        <span class="font-medium text-text-active">Bukti opname {{ $namaBahan }}</span>
        · {{ $jejak->transfers->isEmpty() ? 'tidak ada transfer' : $jejak->transfers->count() . ' transfer' }}
        @if($rusakTerima > 0)
            · <span class="text-rose-600 dark:text-rose-400">rusak saat terima {{ $qty($rusakTerima) }} {{ $satuan }}</span>
        @endif
    </summary>

    <div class="pb-3 space-y-3">
        <div class="overflow-x-auto">
            <p class="font-semibold text-text-active">Transfer masuk</p>
            @if($jejak->transfers->isEmpty())
                <p class="text-text-muted">Tidak ada. Bahan memakai stok Gudang Operasional.</p>
            @else
            <table class="tbl-rapi tbl-rapi-kecil table-fixed min-w-[56rem]">
                <thead>
                    <tr>
                        <th scope="col" class="w-60">Transfer</th>
                        <th scope="col" class="num w-28">Diminta</th>
                        <th scope="col" class="num w-28">Dikirim</th>
                        <th scope="col" class="num w-28">Diterima baik</th>
                        <th scope="col" class="sela">Supplier</th>
                        <th scope="col" class="w-48">Penerimaan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($jejak->transfers as $t)
                    @php $lebihKirim = $t->qty_diminta === null ? 0 : $t->qty_dikirim - $t->qty_diminta; @endphp
                    <tr class="baris">
                        <td class="whitespace-nowrap">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('transfers.show', $t->transfer_id) }}" class="{{ $tautan }} tabular-nums">{{ $t->no_transaksi }}</a>
                                @if($t->status !== 'selesai')
                                    <x-badge :variant="$t->status" size="xs">{{ ucfirst($t->status) }}</x-badge>
                                @endif
                            </div>
                            <span class="sub">
                                @if($t->request_id)
                                    <a href="{{ route('requests.show', $t->request_id) }}" class="hover:underline">{{ $t->no_request }}</a>
                                @endif
                                @if($t->tambahan)
                                    · Bahan tambahan
                                @endif
                            </span>
                        </td>
                        <td class="num redup">{{ $t->qty_diminta === null ? '-' : $qty($t->qty_diminta) }}</td>
                        <td class="num">
                            {{ $qty($t->qty_dikirim) }}
                            @if($lebihKirim > 0)
                                <span class="sub">+{{ $qty($lebihKirim) }} lebih</span>
                            @endif
                        </td>
                        <td class="num">
                            <span class="font-semibold">{{ $t->status === 'selesai' ? $qty($t->qty_masuk) : '-' }}</span>
                            @if($t->qty_rusak > 0)
                                <span class="block font-medium text-rose-600 dark:text-rose-400">{{ $qty($t->qty_rusak) }} rusak</span>
                                <span class="sub max-w-40 ml-auto whitespace-normal">{{ $t->keterangan_rusak ?: 'Tanpa keterangan' }}</span>
                            @endif
                        </td>
                        <td class="sela">
                            @forelse($t->asal as $a)
                                <div>
                                    {{ $a->supplier }}
                                    <span class="sub">
                                        @can('purchasing.view')
                                            <a href="{{ route('purchasing.show', $a->po_id) }}" class="{{ $tautan }}">{{ $a->no_po }}</a>
                                        @else
                                            {{ $a->no_po }}
                                        @endcan
                                        · {{ $qty($a->qty) }} {{ $satuan }}
                                    </span>
                                </div>
                            @empty
                                {{ $jejak->supplier_master ?: '-' }}
                                @if($jejak->supplier_master)
                                    <span class="sub" title="Lot asal tidak tercatat; ini supplier dari master produk">Dari master produk</span>
                                @endif
                            @endforelse
                        </td>
                        <td class="whitespace-nowrap">
                            @if($t->waktu_diterima)
                                {{ $t->penerima ?: '-' }}
                                <span class="sub">{{ $t->waktu_diterima->format('d/m/Y H:i') }}</span>
                            @else
                                <span class="redup">Belum diterima</span>
                                @if($t->waktu_dikirim)
                                    <span class="sub">Dikirim {{ $t->waktu_dikirim->format('d/m/Y H:i') }}</span>
                                @endif
                            @endif
                            @foreach($t->evidence as $path)
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" target="_blank" rel="noopener" class="{{ $tautan }} block">Lihat bukti{{ count($t->evidence) > 1 ? ' ' . $loop->iteration : '' }}</a>
                            @endforeach
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>

        @if($loss > 0 || $kembali > 0)
        <div>
            <p class="font-semibold text-text-active">Loss &amp; pengembalian</p>
            @if($loss > 0)
                <p class="text-text-muted">
                    Loss <span class="tabular-nums font-medium text-text-active">{{ $qty($loss) }} {{ $satuan }}</span>
                    · {{ \App\Services\BahanTambahanService::ALASAN[$opname->alasan] ?? 'Tanpa alasan' }}
                    @if(filled($opname->keterangan)) · {{ $opname->keterangan }} @endif
                    @if($opname->ditemukan_pada) · <span class="tabular-nums">{{ $opname->ditemukan_pada->format('d/m/Y H:i') }}</span> @endif
                </p>
            @endif
            @if($kembali > 0)
                <p class="text-text-muted">{{ $opname->ikutBom() ? 'Koreksi' : 'Kembali' }} <span class="tabular-nums font-medium text-text-active">{{ $qty($kembali) }} {{ $satuan }}</span></p>
            @endif
        </div>
        @endif

        <div class="overflow-x-auto">
            <p class="font-semibold text-text-active">Mutasi Kartu Stok batch ini</p>
            @if($jejak->mutasi->isEmpty())
                <p class="text-text-muted">Belum ada mutasi.</p>
            @else
            <table class="tbl-rapi tbl-rapi-kecil">
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col">Gudang</th>
                        <th scope="col" class="num">Keluar</th>
                        <th scope="col" class="num">Masuk</th>
                        <th scope="col" class="num">Saldo gudang</th>
                        <th scope="col">Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($jejak->mutasi as $m)
                    <tr class="baris">
                        <td class="whitespace-nowrap tabular-nums redup">{{ $m->tanggal?->format('d/m/Y') }}</td>
                        <td>{{ $m->catatan }}</td>
                        <td class="redup">{{ $m->gudang?->nama }}</td>
                        <td class="num" @if($m->tipe === 'out') data-keluar="{{ $qty($m->qty) }}" @endif>{{ $m->tipe === 'out' ? $qty($m->qty) : '-' }}</td>
                        <td class="num" @if($m->tipe === 'in') data-masuk="{{ $qty($m->qty) }}" @endif>{{ $m->tipe === 'in' ? $qty($m->qty) : '-' }}</td>
                        <td class="num redup">{{ $qty($m->saldo_setelah) }}</td>
                        <td class="whitespace-nowrap redup">{{ $m->creator?->name ?? '-' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>
</details>
