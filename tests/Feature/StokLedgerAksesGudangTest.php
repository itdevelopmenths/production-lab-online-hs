<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokLedgerAksesGudangTest extends TestCase
{
    use RefreshDatabase;

    private Produk $produk;

    private Gudang $milik;

    private Gudang $lain;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->produk = Produk::query()->firstOrFail();
        [$this->milik, $this->lain] = Gudang::active()->orderBy('id')->take(2)->get()->all();

        $this->user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->user->gudangs()->sync([$this->milik->id]);

        foreach ([$this->milik, $this->lain] as $gudang) {
            KartuStok::create([
                'produk_id' => $this->produk->id,
                'gudang_id' => $gudang->id,
                'tipe' => 'in',
                'qty' => 1,
                'saldo_setelah' => 1,
                'tanggal' => now(),
                'referensi_tipe' => 'opname',
            ]);
        }
    }

    private function gudangDiLedger(array $query = []): array
    {
        $nama = $this->actingAs($this->user)
            ->getJson(route('stok.ledger.data', [$this->produk, ...$query]))
            ->assertOk()
            ->json('data.*.gudang_nama');

        return array_values(array_unique($nama));
    }

    public function test_semua_gudang_hanya_berisi_gudang_yang_boleh_diakses(): void
    {
        $this->assertSame([$this->milik->nama], $this->gudangDiLedger());
    }

    public function test_gudang_id_di_luar_akses_tidak_mengembalikan_data(): void
    {
        $this->assertSame([], $this->gudangDiLedger(['gudang_id' => $this->lain->id]));
    }

    public function test_halaman_tidak_menampilkan_gudang_di_luar_akses(): void
    {
        $this->actingAs($this->user)
            ->get(route('stok.ledger', [$this->produk, 'gudang_id' => $this->lain->id]))
            ->assertOk()
            ->assertViewHas('selectedGudang', null)
            ->assertDontSee($this->lain->nama);
    }
}
