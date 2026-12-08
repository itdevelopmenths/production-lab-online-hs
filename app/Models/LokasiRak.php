<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LokasiRak extends Model
{
    public const TIPE_SIMPAN = 'simpan';

    public const TIPE_PENERIMAAN = 'penerimaan';

    public const TIPE_KARANTINA = 'karantina';

    public const KODE_PENERIMAAN = 'RCV';

    protected $table = 'lokasi_rak';

    protected $fillable = ['gudang_id', 'kode', 'rak', 'level', 'bin', 'tipe', 'is_active', 'keterangan'];

    protected $casts = ['is_active' => 'boolean'];

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function lot(): HasMany
    {
        return $this->hasMany(StokLokasi::class, 'lokasi_id');
    }

    public function areaPenerimaan(): bool
    {
        return $this->tipe === self::TIPE_PENERIMAAN;
    }
}
