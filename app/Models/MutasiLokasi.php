<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Buku besar pergerakan per lokasi. Hanya bertambah. */
class MutasiLokasi extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'mutasi_lokasi';

    protected $fillable = [
        'waktu', 'tanggal', 'gudang_id', 'produk_id', 'jenis', 'dari_lokasi_id', 'ke_lokasi_id', 'qty',
        'tanggal_fifo', 'sumber_tipe', 'sumber_id', 'referensi_tipe', 'referensi_id', 'kelompok_id',
        'kartu_stok_id', 'catatan', 'created_by',
    ];

    protected $casts = [
        'waktu' => 'datetime',
        'tanggal' => 'date:Y-m-d',
        'tanggal_fifo' => 'date:Y-m-d',
        'qty' => 'float',
    ];

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function dariLokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiRak::class, 'dari_lokasi_id');
    }

    public function keLokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiRak::class, 'ke_lokasi_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
