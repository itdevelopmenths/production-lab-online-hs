<?php

namespace App\Models;

use App\Services\Purchasing\PurchasingImporService;
use App\Support\MataUang;
use App\Traits\AuditableOperation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasUuids, AuditableOperation;

    protected $fillable = [
        'no_po',
        'no_invoice',
        'no_referensi_supplier',
        'supplier_id',
        'gudang_id',
        'tanggal',
        'eta',
        'eta_supplier',
        'sumber_dana',
        'status',
        'stage_aktif',
        'revisi_ke',
        'alasan_batal',
        'dibatalkan_oleh',
        'dari_analisa',
        'created_by',
        'skema_bayar',
        'tanggal_tempo',
        'subtotal_produk',
        'diskon_total',
        'ppn_nominal',
        'ongkos_kirim',
        'adjustment',
        'grand_total',
        'status_pembayaran',
        'catatan',
        'mata_uang',
        'kurs_valas',
        'grand_total_valas',
        'kurs_hpp',
        'diskon_valas',
        'ppn_valas',
        'ongkir_valas',
        'adjustment_valas',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'eta' => 'date',
        'eta_supplier' => 'date',
        'tanggal_tempo' => 'date',
        'dari_analisa' => 'boolean',
        'revisi_ke' => 'integer',
        'subtotal_produk' => 'decimal:2',
        'diskon_total' => 'decimal:2',
        'ppn_nominal' => 'decimal:2',
        'ongkos_kirim' => 'decimal:2',
        'adjustment' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'mata_uang' => MataUang::class,
        'kurs_valas' => 'decimal:2',
        'grand_total_valas' => 'decimal:2',
        'kurs_hpp' => 'decimal:4',
        'diskon_valas' => 'decimal:2',
        'ppn_valas' => 'decimal:2',
        'ongkir_valas' => 'decimal:2',
        'adjustment_valas' => 'decimal:2',
    ];

    public const STATUS = ['draft', 'berjalan', 'diajukan', 'disetujui', 'dikirim_ke_gudang', 'selesai', 'dibatalkan'];

    public const STATUS_FINAL = ['selesai', 'dibatalkan'];

    public function scopeBelumSelesai(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNotIn($this->qualifyColumn('status'), self::STATUS_FINAL);
    }
    public const SKEMA_BAYAR = ['tempo', 'termin', 'pelunasan', 'cash'];
    public const STATUS_PEMBAYARAN = ['belum_lunas', 'lunas', 'overdue', 'batal'];

    public function stages(): HasMany
    {
        return $this->hasMany(PoStage::class, 'po_id')->orderBy('urutan')->orderBy('putaran');
    }

    /**
     * PO alur 8 tahap = PO yang punya baris po_stage (semua PO hasil store()).
     * PO legacy tidak punya baris tahap. Kolom stage_aktif tidak bisa dipakai
     * sebagai pembeda karena NOT NULL dengan default 'perencanaan'.
     */
    public function usesStageFlow(): bool
    {
        // Query daftar bisa menyertakan withExists('stages as has_stages') agar tanpa N+1.
        if (array_key_exists('has_stages', $this->attributes)) {
            return (bool) $this->attributes['has_stages'];
        }

        return $this->relationLoaded('stages')
            ? $this->stages->isNotEmpty()
            : $this->stages()->exists();
    }

    /**
     * Tahap aktif sejak ketika PO terlihat oleh user gudang (tanpa hak edit).
     */
    public const GUDANG_VISIBLE_STAGES = [
        PoStage::STAGE_5,
        PoStage::STAGE_6,
        PoStage::STAGE_7,
        PoStage::STAGE_8,
        PoStage::LEGACY_STAGE_PENGEMASAN,
    ];

    /**
     * Status legacy yang membuat PO terlihat oleh gudang.
     */
    public const GUDANG_VISIBLE_STATUSES = ['dikirim_ke_gudang', 'diterima', 'selesai'];

    /**
     * PO terlihat oleh gudang jika: status legacy gudang (dikirim_ke_gudang/diterima/selesai),
     * ATAU tahap aktif sudah mencapai Tahap 5 (PO Terbit) atau setelahnya.
     * PO legacy tanpa baris tahap yang masih draft/diajukan tidak terlihat.
     */
    public function scopeVisibleToGudang(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function ($q) {
            $q->whereIn('purchase_orders.status', self::GUDANG_VISIBLE_STATUSES)
                ->orWhereIn('purchase_orders.stage_aktif', self::GUDANG_VISIBLE_STAGES);
        });
    }

    /**
     * Tahap setelah approval Manager (PO sudah terkunci & pasti dipesan), sebelum stok diposting.
     */
    public const STAGES_DISETUJUI_BELUM_DITERIMA = [
        PoStage::STAGE_4,
        PoStage::STAGE_5,
        PoStage::STAGE_6,
        PoStage::STAGE_7,
        PoStage::STAGE_8,
        PoStage::LEGACY_STAGE_PENGEMASAN,
    ];

    /**
     * PO "akan datang" untuk analisa & stok berjalan: sudah disetujui Manager, belum selesai/batal.
     * Draft, konfirmasi supplier, dan menunggu approval TIDAK dihitung karena belum pasti dipesan.
     * Sama dengan isApprovedForPayment(), termasuk PO legacy tanpa baris tahap.
     */
    public function scopeDisetujuiBelumDiterima(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query
            ->whereNotIn('purchase_orders.status', ['selesai', 'dibatalkan'])
            ->where(function ($q) {
                $q->whereIn('purchase_orders.status', ['disetujui', 'dikirim_ke_gudang'])
                    ->orWhereIn('purchase_orders.stage_aktif', self::STAGES_DISETUJUI_BELUM_DITERIMA)
                    ->orWhere(fn ($legacy) => $legacy->where('purchase_orders.status', 'berjalan')->whereDoesntHave('stages'));
            });
    }

    /**
     * Aturan yang sama dengan scopeVisibleToGudang untuk satu instance.
     */
    public function isVisibleToGudang(): bool
    {
        return in_array($this->status, self::GUDANG_VISIBLE_STATUSES, true)
            || in_array($this->stage_aktif, self::GUDANG_VISIBLE_STAGES, true);
    }

    public function pengiriman(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PoPengiriman::class, 'po_id');
    }

    public function revisis(): HasMany
    {
        return $this->hasMany(PoRevisi::class, 'po_id')->orderBy('revisi_ke');
    }

    public function logPerubahan(): HasMany
    {
        return $this->hasMany(PoLogPerubahan::class, 'po_id')->orderByDesc('diubah_pada');
    }

    public function leadTime(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PoLeadTime::class, 'po_id');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }

    public function currentStageRow(): ?PoStage
    {
        return $this->stages()
            ->where('stage', $this->stage_aktif)
            ->where('status', 'berjalan')
            ->latest('putaran')
            ->first();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'po_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'po_id');
    }

    public function termins(): HasMany
    {
        return $this->hasMany(PurchaseOrderTermin::class, 'po_id')->orderBy('termin_ke');
    }

    public function barangDatang(): HasMany
    {
        return $this->hasMany(BarangDatang::class, 'po_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalNilai(): float
    {
        if ((float) $this->grand_total > 0) {
            return (float) $this->grand_total;
        }

        if (array_key_exists('total_nilai', $this->attributes)) {
            return (float) ($this->attributes['total_nilai'] ?? 0);
        }

        if ($this->relationLoaded('items')) {
            return (float) $this->items->sum('harga_total');
        }

        return (float) $this->items()->sum('harga_total');
    }

    public function totalDibayar(): float
    {
        if (array_key_exists('total_dibayar', $this->attributes)) {
            return (float) ($this->attributes['total_dibayar'] ?? 0);
        }

        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->sum('nominal');
        }

        return (float) $this->payments()->sum('nominal');
    }

    public function sisaTagihan(): float
    {
        if ($this->status === 'dibatalkan') {
            return 0.0;
        }

        return max(0, $this->totalNilai() - $this->totalDibayar());
    }

    /** Saldo dihitung dalam mata uang PO (bukan Rupiah) untuk PO impor yang punya kurs dan total USD. */
    public function hitungDalamValas(): bool
    {
        return $this->pakaiValas() && $this->grand_total_valas !== null;
    }

    public function dibayarValas(): float
    {
        if (array_key_exists('total_dibayar_valas', $this->attributes)) {
            return (float) ($this->attributes['total_dibayar_valas'] ?? 0);
        }

        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->sum('nominal_valas');
        }

        return (float) $this->payments()->sum('nominal_valas');
    }

    public function sisaValas(): float
    {
        if ($this->status === 'dibatalkan') {
            return 0.0;
        }

        return max(0, round((float) $this->grand_total_valas - $this->dibayarValas(), 2));
    }

    /** Selisih Rupiah aktual terhadap kurs PO; positif = Rupiah yang keluar lebih besar dari estimasi. */
    public function selisihKurs(): float
    {
        $payments = $this->relationLoaded('payments') ? $this->payments : $this->payments()->get();
        $kursPo = (float) $this->kurs_valas;

        return round($payments->whereNotNull('nominal_valas')->sum(
            fn ($p) => (float) $p->nominal - PurchasingImporService::keRupiah((float) $p->nominal_valas, $kursPo)
        ), 2);
    }

    /** Label uang untuk daftar dan detail: mata uang PO untuk PO impor ber-kurs, Rupiah untuk lainnya. */
    public function totalLabel(): string
    {
        return $this->hitungDalamValas()
            ? $this->formatValas((float) $this->grand_total_valas)
            : $this->formatRupiah($this->totalNilai());
    }

    public function dibayarLabel(): string
    {
        return $this->hitungDalamValas()
            ? $this->formatValas($this->dibayarValas())
            : $this->formatRupiah($this->totalDibayar());
    }

    public function sisaLabel(): string
    {
        return $this->hitungDalamValas()
            ? $this->formatValas($this->sisaValas())
            : $this->formatRupiah($this->sisaTagihan());
    }

    private function formatValas(float $valas): string
    {
        return $this->mataUang()->format($valas);
    }

    private function formatRupiah(float $rupiah): string
    {
        return 'Rp '.number_format($rupiah, 0, ',', '.');
    }

    public function isLunas(): bool
    {
        if ($this->hitungDalamValas()) {
            return $this->status !== 'dibatalkan'
                && $this->status_pembayaran !== 'batal'
                && $this->sisaValas() <= 0.001
                && (float) $this->grand_total_valas > 0;
        }

        return $this->status !== 'dibatalkan'
            && $this->status_pembayaran !== 'batal'
            && $this->sisaTagihan() <= 0
            && $this->totalNilai() > 0;
    }

    /**
     * Cek apakah PO memiliki usulan revisi komitmen yang masih menunggu keputusan.
     */
    public function hasPendingRevision(): bool
    {
        if (array_key_exists('has_pending_revisi', $this->attributes)) {
            return (bool) $this->attributes['has_pending_revisi'];
        }

        if ($this->relationLoaded('revisis')) {
            return $this->revisis->where('status', PoRevisi::STATUS_MENUNGGU)->isNotEmpty();
        }

        return $this->revisis()->where('status', PoRevisi::STATUS_MENUNGGU)->exists();
    }

    /**
     * Cek apakah PO berstatus dibatalkan.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'dibatalkan';
    }

    /**
     * Jenis lembar rincian bahan untuk supplier: 'permintaan' selama konfirmasi
     * supplier, 'pemesanan' setelah disetujui Manager, null bila belum tersedia.
     */
    public function jenisRincianBahan(): ?string
    {
        if ($this->isCancelled()) {
            return null;
        }

        if ($this->isApprovedForPayment()) {
            return 'pemesanan';
        }

        return $this->usesStageFlow() && $this->stage_aktif === PoStage::STAGE_3
            ? 'permintaan'
            : null;
    }

    /**
     * Cek apakah PO sudah disetujui Manager sehingga pembayaran boleh dicatat.
     *
     * PO bertahap tetap berstatus 'berjalan' dari Tahap 1 sampai 8, jadi
     * persetujuan dibaca dari posisi stage_aktif (lewat Tahap Approval, urutan 3). PO alur
     * legacy tidak memakai tahap (kolom stage_aktif di DB default 'perencanaan'
     * dan tidak pernah bergerak), sehingga persetujuannya dibaca dari status:
     * status legacy tersebut tidak pernah dipakai PO bertahap. PO tanpa baris
     * tahap berstatus 'berjalan' (hasil backfill status legacy) dianggap disetujui.
     */
    public function isApprovedForPayment(): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        if (in_array($this->status, ['disetujui', 'dikirim_ke_gudang', 'selesai'], true)) {
            return true;
        }

        if ($this->stage_aktif === PoStage::LEGACY_STAGE_PENGEMASAN) {
            return true;
        }

        $posisi = array_search($this->stage_aktif, PoStage::STAGES, true);

        // Urutan: 1 perencanaan, 2 konfirmasi_supplier, 3 approval, 4 pembayaran dst.
        // Disetujui Manager = sudah melewati approval (posisi >= 4).
        if ($posisi !== false && $posisi >= 4) {
            return true;
        }

        // PO legacy 'berjalan' tanpa baris tahap (hasil backfill migrasi): tidak ada
        // jalur persetujuan lagi, dianggap sudah disetujui. Draft/diajukan legacy tetap diblokir.
        return $this->status === 'berjalan' && ! $this->usesStageFlow();
    }

    /**
     * Cek apakah PO sudah memasuki status final (selesai atau dibatalkan).
     */
    public function isFinal(): bool
    {
        return in_array($this->status, ['selesai', 'dibatalkan'], true);
    }

    /**
     * No. Invoice & ETA boleh diubah lewat modal sejak PO keluar dari draft sampai final.
     * PO yang masih draft memakai halaman Edit PO penuh.
     */
    /** PO impor yang punya kurs: semua uang diinput dan ditampilkan dalam mata uang PO (USD/EUR). */
    public function pakaiValas(): bool
    {
        return (float) $this->kurs_valas > 0;
    }

    /** Mata uang PO impor; PO berkurs tanpa isian dianggap USD (semua PO impor lama). */
    public function mataUang(): MataUang
    {
        return $this->mata_uang ?? MataUang::USD;
    }

    public function keValas(float $rupiah): float
    {
        return round($rupiah / (float) $this->kurs_valas, 2);
    }

    /** HPP Rupiah dalam mata uang PO (2-4 desimal), memakai kurs HPP bila sudah terkunci. Null untuk PO tanpa kurs. */
    public function pratinjauHpp(float $hppRupiah): ?string
    {
        if (! $this->pakaiValas()) {
            return null;
        }

        $angka = number_format($hppRupiah / (float) ($this->kurs_hpp ?: $this->kurs_valas), 4);

        return $this->mataUang()->simbol().preg_replace('/(\.\d\d\d*?)0+$/', '$1', $angka);
    }

    /** Nilai Rupiah tersimpan dalam mata uang PO: "$1,000.00" atau "Rp 16.000.000". */
    public function uang(float $rupiah): string
    {
        return $this->pakaiValas()
            ? $this->mataUang()->format($this->keValas($rupiah))
            : 'Rp '.number_format($rupiah, 0, ',', '.');
    }

    public function canEditInvoiceEta(): bool
    {
        return $this->status !== 'draft' && ! $this->isFinal();
    }

    /** Relasi yang disentuh dokumen cetak PO. Urutan item dikunci agar nomor baris sama di tiap cetakan. */
    public static function relasiCetak(): array
    {
        return [
            'supplier',
            'gudang',
            'items' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
            'items.produk:id,sku,nama,satuan',
            'creator:id,name',
            'stages.picUser:id,name',
            'termins',
        ];
    }

    /** Baris approval selesai dari putaran terakhir. Membutuhkan relasi stages yang sudah dimuat. */
    public function approvalSelesai(): ?PoStage
    {
        return $this->stages
            ->where('stage', PoStage::STAGE_2)
            ->where('status', 'selesai')
            ->sortByDesc('putaran')
            ->first();
    }

    public function alasanTidakBisaCetakPoLokal(): ?string
    {
        return $this->supplier?->kategori !== 'lokal'
            ? 'Cetak PO hanya tersedia untuk supplier lokal.'
            : $this->alasanUmumTidakBisaCetak();
    }

    /** Aturan cetak sesuai kategori supplier: impor butuh harga USD di semua item. */
    public function alasanTidakBisaCetakPo(): ?string
    {
        if ($this->supplier?->kategori !== 'impor') {
            return $this->alasanTidakBisaCetakPoLokal();
        }

        return $this->alasanUmumTidakBisaCetak()
            ?? ($this->items->contains(fn ($item) => $item->harga_total_valas === null)
                ? 'Harga '.$this->mataUang()->value.' belum diisi untuk semua item PO ini.'
                : null);
    }

    private function alasanUmumTidakBisaCetak(): ?string
    {
        return match (true) {
            $this->isCancelled() => 'PO yang dibatalkan tidak dapat dicetak.',
            $this->approvalSelesai() === null => 'Belum ada catatan persetujuan Manager untuk PO ini.',
            default => null,
        };
    }

    public function bisaDicetakPo(): bool
    {
        return $this->alasanTidakBisaCetakPo() === null;
    }

    public function bisaDicetakPoLokal(): bool
    {
        return $this->alasanTidakBisaCetakPoLokal() === null;
    }

    public function labelTermOfPayment(): string
    {
        return match ($this->skema_bayar) {
            'tempo' => $this->tanggal && $this->tanggal_tempo
                ? 'TOP '.(int) abs($this->tanggal->diffInDays($this->tanggal_tempo)).' Hari'
                : 'Tempo',
            'termin' => 'Termin '.$this->termins->count().' kali',
            'pelunasan' => 'Pelunasan',
            default => 'Cash',
        };
    }

    /** Skema pembayaran dalam bahasa Inggris, untuk PO impor. */
    public function labelPaymentTerms(): string
    {
        return match ($this->skema_bayar) {
            'tempo' => $this->tanggal && $this->tanggal_tempo
                ? 'TOP '.(int) abs($this->tanggal->diffInDays($this->tanggal_tempo)).' Days'
                : 'Credit',
            'termin' => $this->termins->count().' Installments',
            'pelunasan' => 'Full Payment',
            default => 'Cash',
        };
    }

    public function refreshStatusPembayaran(): void
    {
        if ($this->isCancelled()) {
            $this->status_pembayaran = 'batal';

            return;
        }

        $total = $this->totalNilai();
        $dibayar = $this->totalDibayar();

        $lunas = $this->hitungDalamValas()
            ? $this->sisaValas() <= 0.001 && (float) $this->grand_total_valas > 0
            : $dibayar >= $total && $total > 0;

        if ($lunas) {
            $this->status_pembayaran = 'lunas';
        } else {
            // 1. Cek apakah ada termin yang overdue (baik dari status kolom atau tanggal_tempo lewat)
            $hasOverdue = false;
            if ($this->relationLoaded('termins') && $this->termins->count() > 0) {
                $hasOverdue = $this->termins->where('status', '!=', 'lunas')
                    ->contains(fn ($tm) => $tm->status === 'overdue' || ($tm->tanggal_tempo && $tm->tanggal_tempo->isPast() && ! $tm->tanggal_tempo->isToday()));
            } else {
                $hasOverdue = $this->termins()
                    ->where('status', '!=', 'lunas')
                    ->where(function ($q) {
                        $q->where('status', 'overdue')
                          ->orWhereDate('tanggal_tempo', '<', now()->toDateString());
                    })
                    ->exists();
            }

            // 2. Cek apakah PO tempo memiliki tanggal_tempo atau ETA yang sudah lewat hari ini
            if (! $hasOverdue && $this->skema_bayar === 'tempo') {
                if ($this->tanggal_tempo && $this->tanggal_tempo->isPast() && ! $this->tanggal_tempo->isToday()) {
                    $hasOverdue = true;
                } elseif (! $this->tanggal_tempo && $this->eta && $this->eta->isPast() && ! $this->eta->isToday()) {
                    $hasOverdue = true;
                }
            } elseif (! $hasOverdue && $this->eta && $this->eta->isPast() && ! $this->eta->isToday()) {
                $hasOverdue = true;
            }

            if ($hasOverdue) {
                $this->status_pembayaran = 'overdue';
            } else {
                $this->status_pembayaran = 'belum_lunas';
            }
        }
    }
}
