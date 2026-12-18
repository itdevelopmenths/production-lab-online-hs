<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    private function coba(User|string $user, string $password = 'salah-sekali')
    {
        return $this->post('/login', [
            'email' => $user instanceof User ? $user->email : $user,
            'password' => $password,
        ]);
    }

    private function kunci(User $user): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->coba($user);
        }
    }

    public function test_percobaan_keenam_ditolak(): void
    {
        $user = User::factory()->create();
        $this->kunci($user);

        $this->coba($user, 'password')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('email'));
    }

    public function test_hitungan_per_email_direset_saat_berhasil(): void
    {
        $user = User::factory()->create();

        for ($putaran = 0; $putaran < 2; $putaran++) {
            $this->post('/logout');
            for ($i = 0; $i < 4; $i++) {
                $this->coba($user);
            }
            $this->coba($user, 'password');
        }

        $this->assertAuthenticated();
    }

    public function test_email_lain_dari_ip_sama_tidak_ikut_terkunci(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $this->kunci($a);

        $this->coba($b, 'password');

        $this->assertAuthenticatedAs($b);
    }

    public function test_dua_puluh_satu_percobaan_per_ip_ditolak(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $this->coba("orang{$i}@heavenscent.id");
        }

        $this->coba($user, 'password')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('email'));
    }

    public function test_kunci_terbuka_setelah_satu_menit(): void
    {
        $user = User::factory()->create();
        $this->kunci($user);
        $this->travel(61)->seconds();

        $this->coba($user, 'password');

        $this->assertAuthenticated();
    }
}
