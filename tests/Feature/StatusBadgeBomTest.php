<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusBadgeBomTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_validasi_impor_bom_memakai_badge_bersama(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->get(route('bom.import-page'))
            ->assertOk()
            ->assertSee('<span class="st st--done">Siap disimpan</span>', false)
            ->assertSee('<span class="st st--waiting" :title="row.error">Sudah terdaftar</span>', false)
            ->assertSee('<span class="st st--bad">Tidak valid</span>', false);
    }
}
