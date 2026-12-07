<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GudangAlamatPengirimanTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'alamat' => 'Komplek Sinar Buduran III, Blok A-45, Sidoarjo 61252',
        'pic_nama' => 'Yumna',
        'pic_telepon' => '+62 822-2932-6357',
        'jam_bongkar' => 'Senin–Sabtu (08.00–14.00 WIB)',
    ];

    private Gudang $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'kode' => 'GD-PUSAT',
            'nama' => 'Gudang Bahan Baku Pusat',
            'tipe' => 'bahan_baku',
            'status' => 'aktif',
            'is_pusat' => 1,
        ], $extra);
    }

    public function test_manager_can_save_shipping_address_fields(): void
    {
        $this->put(route('gudang.update', $this->gudang), $this->payload(self::FIELDS))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::FIELDS, $this->gudang->fresh()->only(array_keys(self::FIELDS)));
    }

    public function test_shipping_address_fields_are_optional(): void
    {
        $this->put(route('gudang.update', $this->gudang), $this->payload())
            ->assertSessionHasNoErrors();

        foreach (array_keys(self::FIELDS) as $field) {
            $this->assertNull($this->gudang->fresh()->getAttributes()[$field], $field);
        }
    }

    public function test_shipping_address_fields_respect_max_length(): void
    {
        $this->put(route('gudang.update', $this->gudang), $this->payload([
            'alamat' => str_repeat('a', 501),
            'pic_nama' => str_repeat('a', 101),
            'pic_telepon' => str_repeat('1', 31),
            'jam_bongkar' => str_repeat('a', 101),
        ]))->assertSessionHasErrors(['alamat', 'pic_nama', 'pic_telepon', 'jam_bongkar']);
    }

    public function test_edit_form_shows_shipping_address_fields(): void
    {
        $this->gudang->forceFill(['pic_nama' => 'Yumna'])->save();

        $this->get(route('gudang.edit', $this->gudang))
            ->assertOk()
            ->assertSee('name="pic_nama"', false)
            ->assertSee('Yumna');
    }
}
