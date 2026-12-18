<?php

namespace App\Models;

use App\Traits\AuditableMasterData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LokasiRak extends Model
{
    use AuditableMasterData;

    public const TIPE_SIMPAN = 'simpan';

    public const TIPE_PENERIMAAN = 'penerimaan';

    public const KODE_PENERIMAAN = 'RCV';

    protected $table = 'lokasi_rak';

    protected $fillable = ['gudang_id', 'kode', 'rak', 'level', 'bin', 'tipe', 'is_active', 'keterangan'];

    protected $casts = ['is_active' => 'boolean'];

    /** Kode lokasi hanya unik per gudang, jadi nama gudang ikut ditulis di log. */
    public function getAuditItemName(): string
    {
        $gudang = Gudang::whereKey($this->gudang_id)->value('nama');

        return $gudang ? "{$this->kode} ({$gudang})" : (string) $this->kode;
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function lot(): HasMany
    {
        return $this->hasMany(StokLokasi::class, 'lokasi_id');
    }

    /** Menambah atribut `terisi`: masih ada sisa lot di lokasi ini. */
    public function scopeDenganTerisi(Builder $query): void
    {
        $query->withExists(['lot as terisi' => fn ($q) => $q->where('qty_sisa', '>', 0)]);
    }

    public function areaPenerimaan(): bool
    {
        return $this->tipe === self::TIPE_PENERIMAAN;
    }
}
