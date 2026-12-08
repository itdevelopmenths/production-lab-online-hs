<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Models\User;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\LokasiService;
use App\Services\StokService;

trait SiapkanRak
{
    protected Gudang $pusat;

    protected Produk $botol;

    protected LokasiRak $binA;

    protected LokasiRak $binB;

    protected LokasiRak $rcv;

    protected function siapkanRak(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
        $this->pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->pusat->forceFill(['pakai_lokasi_rak' => true, 'allow_negative_stock' => false])->save();
        $this->botol = $this->produkRak('B-RAK-1');
        $this->binA = $this->bin('B01');
        $this->binB = $this->bin('B02');
        $this->rcv = app(LokasiService::class)->areaPenerimaan($this->pusat->id);
    }

    protected function produkRak(string $sku): Produk
    {
        $kategori = Kategori::firstOrCreate(['nama' => 'Kemasan Rak'], ['dicatat_di_rak' => true]);

        return Produk::create(['kategori_id' => $kategori->id, 'sku' => $sku, 'nama' => "Botol {$sku}", 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
    }

    protected function bin(string $bin): LokasiRak
    {
        return LokasiRak::create(['gudang_id' => $this->pusat->id, 'kode' => "RB01-L01-{$bin}", 'rak' => 'RB01', 'level' => 'L01', 'bin' => $bin, 'tipe' => 'simpan', 'is_active' => true]);
    }

    protected function isi(LokasiRak $lokasi, float $qty, string $tanggal = '2026-11-01', ?Produk $produk = null): StokLokasi
    {
        $produk ??= $this->botol;
        app(StokService::class)->masuk($produk->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: LokasiKonteks::masuk($lokasi->id, $tanggal));

        return StokLokasi::where('lokasi_id', $lokasi->id)->where('produk_id', $produk->id)->whereDate('tanggal_fifo', $tanggal)->firstOrFail();
    }

    protected function saldoRak(?Produk $produk = null): float
    {
        return (float) StokLokasi::where('produk_id', ($produk ?? $this->botol)->id)->where('gudang_id', $this->pusat->id)->sum('qty_sisa');
    }
}
