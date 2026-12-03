<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StokLapisanPemakaian extends Model
{
    protected $table = 'stok_lapisan_pemakaian';

    protected $fillable = [
        'lapisan_id',
        'kartu_stok_id',
        'qty',
        'hpp_satuan',
        'transfer_item_id',
        'dipulihkan_pada',
    ];

    protected $casts = [
        'qty' => 'float',
        'hpp_satuan' => 'float',
        'dipulihkan_pada' => 'datetime',
    ];

    public function lapisan(): BelongsTo
    {
        return $this->belongsTo(StokLapisan::class, 'lapisan_id');
    }

    public function kartuStok(): BelongsTo
    {
        return $this->belongsTo(KartuStok::class, 'kartu_stok_id');
    }

    public function transferItem(): BelongsTo
    {
        return $this->belongsTo(TransferItem::class, 'transfer_item_id');
    }
}
