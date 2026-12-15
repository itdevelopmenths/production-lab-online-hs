<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpname extends Model
{
    use HasUuids;

    protected $table = 'stock_opname';

    protected $fillable = [
        'batch_id',
        'bahan_id',
        'pemakaian_teoritis',
        'pemakaian_aktual',
        'qty_loss',
        'qty_kembali',
        'ikut_bom',
        'keterangan',
        'alasan',
        'ditemukan_pada',
    ];

    protected $casts = [
        'pemakaian_teoritis' => 'decimal:2',
        'pemakaian_aktual' => 'decimal:2',
        'qty_loss' => 'decimal:2',
        'qty_kembali' => 'decimal:2',
        'ikut_bom' => 'boolean',
        'ditemukan_pada' => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchProduksi::class, 'batch_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'bahan_id');
    }

    /** Baris rekonsiliasi: pemakaian_aktual = Terpakai, loss dicatat terpisah. */
    public function formatBaru(): bool
    {
        return $this->qty_loss !== null;
    }

    /** Aturan BOM: pemakaian_aktual = Resep - Koreksi, qty_kembali = Koreksi. */
    public function ikutBom(): bool
    {
        return (bool) $this->ikut_bom;
    }

    /** Terpakai yang ditampilkan: aturan BOM memasukkan Loss, baris lama apa adanya. */
    public function terpakai(): float
    {
        return (float) $this->pemakaian_aktual + ($this->ikutBom() ? (float) $this->qty_loss : 0.0);
    }

    /** Variance = (terpakai + loss) - teoritis (positif = boros). Baris lama: loss sudah di dalam aktual. */
    public function variance(): float
    {
        return (float) $this->pemakaian_aktual + (float) $this->qty_loss - (float) $this->pemakaian_teoritis;
    }
}
