<?php

namespace App\Models;

use App\Traits\AuditableOperation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PickingList extends Model
{
    use AuditableOperation, HasUuids;

    protected $table = 'picking_list';

    public const STATUS = [
        'draft' => 'Draft',
        'siap_ambil' => 'Siap Ambil',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    /** Status yang masih mencadangkan lot. */
    public const AKTIF = ['draft', 'siap_ambil'];

    protected $fillable = [
        'no_picking', 'transfer_id', 'request_id', 'gudang_id', 'status', 'pic_user_id',
        'dicetak_pada', 'jumlah_cetak', 'alasan_batal', 'created_by',
    ];

    protected $casts = [
        'dicetak_pada' => 'datetime',
        'jumlah_cetak' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PickingListItem::class, 'picking_list_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
    }

    public function stockRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'request_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereIn('status', self::AKTIF);
    }

    public function bisaDiubah(): bool
    {
        return in_array($this->status, self::AKTIF, true);
    }

    public function bisaDicetak(): bool
    {
        return in_array($this->status, ['siap_ambil', 'selesai'], true);
    }

    public function getAuditReferenceNumber(): string
    {
        return (string) $this->no_picking;
    }

    public function getAuditModuleName(): string
    {
        return 'picking_list';
    }
}
