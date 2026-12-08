<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu lot: qty sebuah SKU di satu lokasi dengan tanggal FIFO dan asal yang sama. */
class StokLokasi extends Model
{
    protected $table = 'stok_lokasi';

    protected $fillable = ['gudang_id', 'lokasi_id', 'produk_id', 'tanggal_fifo', 'sumber_tipe', 'sumber_id', 'qty_sisa'];

    protected $casts = [
        // Format tanpa jam agar pencarian dan unique index sama di SQLite dan PostgreSQL.
        'tanggal_fifo' => 'date:Y-m-d',
        'qty_sisa' => 'float',
    ];

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiRak::class, 'lokasi_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }
}
