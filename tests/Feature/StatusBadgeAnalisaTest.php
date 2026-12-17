<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusBadgeAnalisaTest extends TestCase
{
    use RefreshDatabase;

    public function test_analisa_memakai_peta_status_bersama(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $html = $this->get(route('analisa.index'))->assertOk()->getContent();

        $this->assertStringContainsString('st st--', $html);
        $this->assertStringNotContainsString('>ORDER</span>', $html);
        $this->assertStringContainsString('<span class="st st--done">Aktif</span>', $html);
    }
}
