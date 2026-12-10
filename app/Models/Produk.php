<?php

namespace App\Models;

use App\Exceptions\LokasiException;
use App\Traits\AuditableMasterData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Produk extends Model
{
    use AuditableMasterData;

    protected $table = 'produk';

    protected $fillable = [
        'kategori_id',
        'varian_id',
        'supplier_id',
        'sku',
        'nama',
        'nama_produk',
        'tipe',
        'satuan',
        'faktor_konversi',
        'satuan_order_moq',
        'harga_hpp',
        'profil_analisa',
        'klasifikasi_abc_id',
        'is_active',
    ];

    protected $casts = [
        'satuan_order_moq' => 'decimal:2',
        'harga_hpp' => 'decimal:4',
        'faktor_konversi' => 'decimal:4',
        'klasifikasi_abc_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public const TIPE = ['bahan', 'kemas', 'produk_jadi'];

    public const SUPPLIABLE_TIPES = ['bahan', 'kemas', 'bahan_baku', 'kemasan'];

    /**
     * Kelompok menu Master Produk: "bahan" (Bahan Baku & Kemasan) dan "produk_jadi".
     * Datanya tetap satu tabel; kelompok hanya memisahkan tampilan menu.
     */
    public const KELOMPOK_BAHAN = 'bahan';

    public const KELOMPOK_PRODUK_JADI = 'produk_jadi';

    public const KELOMPOK_TIPE = [
        self::KELOMPOK_BAHAN => ['bahan' => 'Bahan Baku', 'kemas' => 'Kemasan / Botol'],
        self::KELOMPOK_PRODUK_JADI => ['produk_jadi' => 'Produk Jadi (Output BOM)'],
    ];

    public static function normalizeKelompok(?string $kelompok): string
    {
        return $kelompok === self::KELOMPOK_PRODUK_JADI ? self::KELOMPOK_PRODUK_JADI : self::KELOMPOK_BAHAN;
    }

    /** Nama izin granular per menu, mis. izinKelompok('edit', 'produk_jadi') = produk.produk_jadi.edit */
    public static function izinKelompok(string $aksi, string $kelompok): string
    {
        return 'produk.'.self::normalizeKelompok($kelompok).'.'.$aksi;
    }

    public static function kelompokDariTipe(?string $tipe): string
    {
        return $tipe === 'produk_jadi' ? self::KELOMPOK_PRODUK_JADI : self::KELOMPOK_BAHAN;
    }

    /** URL daftar produk sesuai kelompok (Bahan & Kemasan tanpa query agar URL lama tetap sama). */
    public static function indexUrl(?string $kelompok = null): string
    {
        return self::normalizeKelompok($kelompok) === self::KELOMPOK_PRODUK_JADI
            ? route('produk.index', ['kelompok' => self::KELOMPOK_PRODUK_JADI])
            : route('produk.index');
    }

    /** Ada lot berisi di gudang yang sudah memakai lokasi rak. Stok tanpa lot tidak dihitung. */
    public static function punyaLotDiGudangRak(array $produkIds): bool
    {
        return DB::table('stok_lokasi')
            ->join('gudang', 'gudang.id', '=', 'stok_lokasi.gudang_id')
            ->where('gudang.pakai_lokasi_rak', true)
            ->whereIn('stok_lokasi.produk_id', $produkIds)
            ->where('stok_lokasi.qty_sisa', '>', 0)
            ->exists();
    }

    protected static function booted(): void
    {
        // Keluar dari aturan rak saat masih ada isi rak meninggalkan lot yatim. Masuk aman: stok lama dimasukkan ke RCV belakangan.
        static::updating(function (Produk $produk) {
            if (! $produk->isDirty('kategori_id')) {
                return;
            }

            $diRak = fn ($id) => (bool) Kategori::whereKey($id)->value('dicatat_di_rak');

            if ($diRak($produk->getOriginal('kategori_id')) && ! $diRak($produk->kategori_id)
                && self::punyaLotDiGudangRak([$produk->id])) {
                throw new LokasiException("Kategori produk {$produk->sku} tidak bisa diubah: stoknya di gudang berlokasi rak masih ada dan kategori tujuan tidak dicatat di rak. Kosongkan stoknya dulu.");
            }
        });

        static::saving(function ($produk) {
            // Keep nama column in sync if not explicitly provided or when master fields change without explicit nama
            if (empty($produk->nama) || (! $produk->isDirty('nama') && ($produk->isDirty('nama_produk') || $produk->isDirty('varian_id')))) {
                if (! empty($produk->nama_produk)) {
                    $varianNama = '';
                    if (! empty($produk->varian_id)) {
                        $varian = $produk->relationLoaded('varian') ? $produk->varian : Varian::find($produk->varian_id);
                        if ($varian) {
                            $varianNama = ' '.$varian->nama;
                        }
                    }
                    $produk->nama = trim($produk->nama_produk.$varianNama);
                }
            }
        });

        static::saved(function ($produk) {
            // Backfill pivot dari kolom legacy supplier_id hanya saat produk baru dibuat atau
            // supplier_id berubah. Jangan menimpa status / menghidupkan kembali relasi yang
            // sudah dinonaktifkan atau dihapus lewat produk_supplier.
            if (empty($produk->supplier_id) || ! ($produk->wasRecentlyCreated || $produk->wasChanged('supplier_id'))) {
                return;
            }

            $exists = DB::table('produk_supplier')
                ->where('produk_id', $produk->id)
                ->where('supplier_id', $produk->supplier_id)
                ->exists();

            if (! $exists) {
                DB::table('produk_supplier')->insert([
                    'produk_id' => $produk->id,
                    'supplier_id' => $produk->supplier_id,
                    'status' => 'aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function getNamaAttribute(?string $value): string
    {
        if (! empty($value)) {
            return $value;
        }

        if (! empty($this->attributes['nama_produk'])) {
            if ($this->relationLoaded('varian') && $this->varian) {
                return "{$this->attributes['nama_produk']} {$this->varian->nama}";
            }
            if (! empty($this->attributes['varian_id'])) {
                $varian = Varian::find($this->attributes['varian_id']);

                return $varian ? "{$this->attributes['nama_produk']} {$varian->nama}" : $this->attributes['nama_produk'];
            }

            return $this->attributes['nama_produk'];
        }

        return '';
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }

    public function varian(): BelongsTo
    {
        return $this->belongsTo(Varian::class, 'varian_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function klasifikasiAbc(): BelongsTo
    {
        return $this->belongsTo(KlasifikasiAbc::class, 'klasifikasi_abc_id');
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'produk_supplier', 'produk_id', 'supplier_id')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function activeSuppliers(): BelongsToMany
    {
        // Aktif = relasi produk_supplier berstatus aktif DAN supplier di master masih aktif
        return $this->suppliers()
            ->wherePivot('status', 'aktif')
            ->where('supplier.is_active', true);
    }

    public function produkSuppliers(): HasMany
    {
        return $this->hasMany(ProdukSupplier::class, 'produk_id');
    }

    /** Relasi master UOM berdasarkan kolom kode satuan. */
    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class, 'satuan', 'kode');
    }

    /** BOM baris di mana produk ini adalah produk jadi. */
    public function bom(): HasMany
    {
        return $this->hasMany(Bom::class, 'produk_jadi_id');
    }

    /** BOM baris di mana produk ini dipakai sebagai bahan. */
    public function bomAsBahan(): HasMany
    {
        return $this->hasMany(Bom::class, 'bahan_id');
    }

    public function stok(): HasMany
    {
        return $this->hasMany(Stok::class, 'produk_id');
    }

    public function kartuStok(): HasMany
    {
        return $this->hasMany(KartuStok::class, 'produk_id');
    }

    public function leadTimeLokalStages(): HasMany
    {
        return $this->hasMany(LeadTimeLokalStage::class, 'produk_id');
    }

    public function leadTimeLokal(): HasOne
    {
        return $this->hasOne(LeadTimeLokal::class, 'produk_id');
    }

    public function analisaLokal(): HasOne
    {
        return $this->hasOne(AnalisaLokal::class, 'produk_id');
    }

    public function rekomendasiOrderLokal(): HasOne
    {
        return $this->hasOne(RekomendasiOrderLokal::class, 'produk_id');
    }

    public function leadTimeImpor(): HasOne
    {
        return $this->hasOne(LeadTimeImpor::class, 'produk_id');
    }

    public function analisaImpor(): HasOne
    {
        return $this->hasOne(AnalisaImpor::class, 'produk_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Produk aktif yang dapat dipasok oleh supplier (bahan baku & kemasan). */
    public function scopeSuppliable($query)
    {
        return $query->whereIn($this->qualifyColumn('tipe'), self::SUPPLIABLE_TIPES)
            ->where($this->qualifyColumn('is_active'), true);
    }

    public function scopeBahan($query)
    {
        return $query->whereIn('tipe', ['bahan', 'kemas']);
    }

    public function scopeKemas($query)
    {
        return $query->where('tipe', 'kemas');
    }

    public function scopeProdukJadi($query)
    {
        return $query->where('tipe', 'produk_jadi');
    }
}
