<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangDatang extends Model
{
    use HasUuids;

    protected $table = 'barang_datang';

    /** Kondisi unloading, ditentukan sistem dari selisih qty fisik terhadap qty PO. */
    public const KONDISI_LABELS = [
        'sesuai' => 'Sesuai',
        'tidak_sesuai_rugi' => 'Tidak Sesuai (Rugi)',
        'tidak_sesuai_untung' => 'Tidak Sesuai (Untung)',
        'campuran' => 'Tidak Sesuai (Rugi & Untung)',
    ];

    protected $fillable = [
        'po_id',
        'tanggal_terima',
        'waktu_tiba',
        'kondisi',
        'status_posting',
        'diposting_oleh',
        'diposting_pada',
        'created_by',
    ];

    protected $casts = [
        'tanggal_terima' => 'date',
        'waktu_tiba' => 'datetime',
        'diposting_pada' => 'datetime',
    ];

    public static function kondisiDariSelisih(float $selisih): string
    {
        return match (true) {
            $selisih < 0 => 'tidak_sesuai_rugi',
            $selisih > 0 => 'tidak_sesuai_untung',
            default => 'sesuai',
        };
    }

    /** @param  array<string>  $kondisiBarang */
    public static function ringkasKondisi(array $kondisiBarang): string
    {
        $tidakSesuai = array_values(array_unique(array_diff($kondisiBarang, ['sesuai'])));

        return match (count($tidakSesuai)) {
            0 => 'sesuai',
            1 => $tidakSesuai[0],
            default => 'campuran',
        };
    }

    // Nilai lama (baik, rusak_sebagian) tetap terbaca lewat fallback.
    public static function labelKondisi(string $kondisi): string
    {
        return self::KONDISI_LABELS[$kondisi] ?? ucwords(str_replace('_', ' ', $kondisi));
    }

    public static function varianKondisi(string $kondisi): string
    {
        return match ($kondisi) {
            'sesuai', 'baik' => 'success',
            'tidak_sesuai_rugi' => 'danger',
            default => 'warning',
        };
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BarangDatangItem::class, 'bardat_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diposting_oleh');
    }
}
