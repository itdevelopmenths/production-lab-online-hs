<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class BarangDatangItem extends Model
{
    use HasUuids;

    protected $table = 'barang_datang_items';

    protected $fillable = [
        'bardat_id',
        'po_item_id',
        'qty_fisik',
        'qty_diterima',
        'selisih',
        'keterangan_selisih',
    ];

    protected $casts = [
        'qty_fisik' => 'decimal:2',
        'qty_diterima' => 'decimal:2',
        'selisih' => 'decimal:2',
    ];

    public function rincian(): HasMany
    {
        // UUID berurutan waktu: baris tampil sesuai urutan penyimpanan.
        return $this->hasMany(BarangDatangRincian::class, 'bardat_item_id')->orderBy('id');
    }

    public function kondisi(): string
    {
        if ($this->rincian->isEmpty()) {
            return BarangDatang::kondisiDariSelisih((float) $this->selisih);
        }

        return self::kondisiDariRincian($this->rincian);
    }

    /** Kondisi dari kelompok tiap baris rincian (array atau model). */
    public static function kondisiDariRincian(iterable $baris): string
    {
        $kondisi = [];
        foreach ($baris as $b) {
            $kondisi[] = match (BarangDatangRincian::JENIS[$b['jenis']]['kelompok']) {
                'rugi' => 'tidak_sesuai_rugi',
                'untung' => 'tidak_sesuai_untung',
                default => 'sesuai',
            };
        }

        return BarangDatang::ringkasKondisi($kondisi);
    }

    /** Stok bersih yang bertambah dari barang ini. */
    public function qtyStok(): float
    {
        if ($this->qty_diterima !== null) {
            return (float) $this->qty_diterima;
        }

        return round((float) $this->qty_fisik - (float) $this->rincian->where('jenis', 'retur')->sum('qty'), 2);
    }

    /** @return Collection<int, array{label: string, kelompok: string, qty: float, catatan: ?string}> */
    public function barisRincian(): Collection
    {
        if ($this->rincian->isEmpty()) {
            $kondisi = $this->kondisi();

            return collect([[
                'label' => BarangDatang::labelKondisi($kondisi),
                'kelompok' => match ($kondisi) {
                    'tidak_sesuai_rugi' => 'rugi',
                    'tidak_sesuai_untung' => 'untung',
                    default => 'sesuai',
                },
                'qty' => (float) ($this->qty_diterima ?? $this->qty_fisik),
                'catatan' => $this->keterangan_selisih,
            ]]);
        }

        return $this->rincian->toBase()->map(fn (BarangDatangRincian $r) => [
            'label' => BarangDatangRincian::JENIS[$r->jenis]['label'],
            'kelompok' => BarangDatangRincian::JENIS[$r->jenis]['kelompok'],
            'qty' => (float) $r->qty,
            'catatan' => $r->catatan,
        ]);
    }

    public function barangDatang(): BelongsTo
    {
        return $this->belongsTo(BarangDatang::class, 'bardat_id');
    }

    public function poItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id');
    }
}
