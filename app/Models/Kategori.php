<?php

namespace App\Models;

use App\Exceptions\LokasiException;
use App\Traits\AuditableMasterData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kategori extends Model
{
    use AuditableMasterData;

    protected $table = 'kategori';

    protected $fillable = [
        'nama',
        'dicatat_di_rak',
    ];

    protected $casts = [
        'dicatat_di_rak' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (Kategori $kategori) {
            // Menyalakan aman: stok lama dimasukkan ke RCV belakangan. Mematikan meninggalkan lot yatim.
            if ($kategori->isDirty('dicatat_di_rak')
                && ! $kategori->dicatat_di_rak
                && Produk::punyaStokDiGudangRak($kategori->produk()->pluck('id')->all())) {
                throw new LokasiException("Centang \"Dicatat di rak\" kategori {$kategori->nama} tidak bisa diubah: masih ada stoknya di gudang berlokasi rak. Kosongkan stoknya dulu.");
            }
        });
    }

    public function varians(): HasMany
    {
        return $this->hasMany(Varian::class, 'kategori_id');
    }

    public function produk(): HasMany
    {
        return $this->hasMany(Produk::class, 'kategori_id');
    }
}
