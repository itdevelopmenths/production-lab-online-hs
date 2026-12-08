<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickingListItem extends Model
{
    use HasUuids;

    protected $table = 'picking_list_items';

    protected $fillable = [
        'picking_list_id', 'transfer_item_id', 'produk_id', 'stok_lokasi_id', 'lokasi_id',
        'tanggal_fifo', 'sumber_tipe', 'sumber_id', 'urutan', 'metode',
        'qty_rekomendasi', 'qty_ambil', 'alasan_override', 'alasan_qty',
    ];

    protected $casts = [
        'tanggal_fifo' => 'date',
        'stok_lokasi_id' => 'integer',
        'qty_rekomendasi' => 'float',
        'qty_ambil' => 'float',
    ];

    public function pickingList(): BelongsTo
    {
        return $this->belongsTo(PickingList::class, 'picking_list_id');
    }

    public function transferItem(): BelongsTo
    {
        return $this->belongsTo(TransferItem::class, 'transfer_item_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiRak::class, 'lokasi_id');
    }
}
