<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MasterDataAudit extends Model
{
    protected $table = 'master_data_audits';

    /** Slug filter => [kelas model, label di UI]. Urutan ini juga urutan di dropdown. */
    public const ENTITAS = [
        'produk' => [Produk::class, 'Produk'],
        'varian' => [Varian::class, 'Varian'],
        'kategori' => [Kategori::class, 'Kategori'],
        'bom' => [Bom::class, 'BOM'],
        'uom' => [Uom::class, 'Satuan (UOM)'],
        'supplier' => [Supplier::class, 'Supplier'],
        'gudang' => [Gudang::class, 'Gudang'],
        'lokasi-rak' => [LokasiRak::class, 'Lokasi Rak'],
        'divisi' => [Divisi::class, 'Divisi'],
        'klasifikasi-abc' => [KlasifikasiAbc::class, 'Klasifikasi ABC'],
        'pengguna' => [User::class, 'Pengguna'],
    ];

    public const EVENT = [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'imported' => 'Diimpor',
    ];

    protected $fillable = [
        'auditable_type',
        'auditable_id',
        'user_id',
        'user_name',
        'item_name',
        'event',
        'old_values',
        'new_values',
        'changed_fields',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getEntitasLabelAttribute(): string
    {
        foreach (self::ENTITAS as [$kelas, $label]) {
            if ($kelas === $this->auditable_type) {
                return $label;
            }
        }

        return class_basename((string) $this->auditable_type);
    }

    public function getEventBadgeAttribute(): string
    {
        $kelas = match ($this->event) {
            'created' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'updated' => 'bg-sky-50 text-sky-700 border-sky-200',
            'deleted' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        };
        $label = self::EVENT[$this->event] ?? ucfirst((string) $this->event);

        return '<span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold '.$kelas.'">'.e($label).'</span>';
    }

    /**
     * Menghasilkan teks deskriptif ringkas dari perubahan data
     */
    public function getFormattedDiffAttribute(): string
    {
        if ($this->event === 'created') {
            return '<span class="text-emerald-700 font-semibold">Data baru dibuat</span>';
        }

        if ($this->event === 'deleted') {
            return '<span class="text-rose-700 font-semibold">Data dihapus dari sistem</span>';
        }

        if ($this->event === 'imported') {
            return '<span class="text-indigo-700 font-semibold">Data diimpor melalui berkas batch</span>';
        }

        $changes = [];
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];

        foreach ($this->changed_fields ?? [] as $field) {
            $from = e(isset($old[$field]) ? (is_array($old[$field]) ? json_encode($old[$field]) : (string) $old[$field]) : '—');
            $to = e(isset($new[$field]) ? (is_array($new[$field]) ? json_encode($new[$field]) : (string) $new[$field]) : '—');
            $fieldLabel = e(ucwords(str_replace('_', ' ', $field)));
            $changes[] = "<span class=\"font-medium text-gray-700\">{$fieldLabel}:</span> <span class=\"text-rose-600 line-through\">{$from}</span> &rarr; <span class=\"text-emerald-600 font-semibold\">{$to}</span>";
        }

        return ! empty($changes) ? implode('<br>', $changes) : '<span class="text-gray-400">Tidak ada perubahan atribut</span>';
    }
}
