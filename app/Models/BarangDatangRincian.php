<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarangDatangRincian extends Model
{
    use HasUuids;

    protected $table = 'barang_datang_rincian';

    public const JENIS = [
        'sesuai' => ['label' => 'Sesuai', 'kelompok' => 'sesuai'],
        'rusak' => ['label' => 'Rusak', 'kelompok' => 'rugi'],
        'susut' => ['label' => 'Susut / Penguapan', 'kelompok' => 'rugi'],
        'reject' => ['label' => 'Reject QC', 'kelompok' => 'rugi'],
        'kurang_kirim' => ['label' => 'Kurang Kirim', 'kelompok' => 'rugi'],
        'free' => ['label' => 'Free / Bonus Supplier', 'kelompok' => 'untung'],
        'lebih_ditagih' => ['label' => 'Lebih Kirim, Ditagih', 'kelompok' => 'untung'],
        'toleransi' => ['label' => 'Toleransi Kemasan / Timbang', 'kelompok' => 'untung'],
        'retur' => ['label' => 'Lebih Kirim, Diretur', 'kelompok' => 'untung'],
    ];

    /** Jenis yang masuk kartu stok lalu keluar lagi sebagai barang rusak. */
    public const JENIS_LOSS = ['rusak', 'susut', 'reject'];

    protected $fillable = [
        'bardat_item_id',
        'jenis',
        'qty',
        'catatan',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
    ];

    public function barangDatangItem(): BelongsTo
    {
        return $this->belongsTo(BarangDatangItem::class, 'bardat_item_id');
    }
}
