<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StokLapisan extends Model
{
    protected $table = 'stok_lapisan';

    public const SUMBER = ['batch', 'transfer', 'saldo_awal', 'penyesuaian'];

    protected $fillable = [
        'produk_id',
        'gudang_id',
        'batch_id',
        'sumber',
        'tanggal_produksi',
        'qty_awal',
        'qty_sisa',
        'hpp_satuan',
    ];

    protected $casts = [
        'tanggal_produksi' => 'date',
        'qty_awal' => 'float',
        'qty_sisa' => 'float',
        'hpp_satuan' => 'float',
    ];

    /** Urutan FIFO: tanggal produksi terlama dulu, lalu urutan buat (id). */
    public function scopeFifo(Builder $query): Builder
    {
        return $query->orderBy('tanggal_produksi')->orderBy('id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchProduksi::class, 'batch_id');
    }

    public function pemakaian(): HasMany
    {
        return $this->hasMany(StokLapisanPemakaian::class, 'lapisan_id');
    }
}
