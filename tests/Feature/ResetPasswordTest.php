<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordDigantiNotification;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const BARU = 'kebun-melati-pagi-17';

    private const TIDAK_VALID = 'Link tidak valid atau kedaluwarsa.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutDefer();
        Notification::fake();
    }

    /** Dipanggil per test: fake pertama yang cocok dengan URL yang menang. */
    private function layananKebocoran(string $isi = '', int $status = 200): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response($isi, $status)]);
    }

    private function reset(User|string $user, string $token, string $password = self::BARU, ?string $konfirmasi = null)
    {
        return $this->post('/reset-password', [
            'token' => $token,
            'email' => $user instanceof User ? $user->email : $user,
            'password' => $password,
            'password_confirmation' => $konfirmasi ?? $password,
        ]);
    }

    public function test_reset_berhasil_membatalkan_sesi_dan_ingat_saya(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create(['remember_token' => 'token-lama']);
        DB::table('sessions')->insert(['id' => 'lama', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->reset($user, Password::createToken($user))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Password berhasil diganti. Silakan login dengan password baru.');

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
        $this->assertNotSame('token-lama', $user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        Notification::assertSentTo($user, PasswordDigantiNotification::class, function ($n) use ($user) {
            $html = (string) $n->toMail($user)->render();

            return str_contains($html, 'baru saja diganti') && ! str_contains($html, self::BARU);
        });
    }

    public function test_token_tidak_bisa_dipakai_dua_kali(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->reset($user, $token);

        $this->reset($user, $token, 'pagar-bambu-sore-42')->assertSessionHasErrors(['email' => self::TIDAK_VALID]);

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
    }

    public function test_token_kedaluwarsa_setelah_30_menit(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(31)->minutes();

        $this->reset($user, $token)->assertSessionHasErrors(['email' => self::TIDAK_VALID]);
    }

    public function test_link_lama_ditolak_setelah_minta_link_baru(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create();
        $lama = Password::createToken($user);
        $this->travel(61)->seconds();
        Password::createToken($user);

        $this->reset($user, $lama)->assertSessionHasErrors(['email' => self::TIDAK_VALID]);
    }

    public function test_email_tidak_dikenal_dan_token_salah_memberi_pesan_sama(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create();

        $this->reset('tidakada@heavenscent.id', 'asal')->assertSessionHasErrors(['email' => self::TIDAK_VALID]);
        $this->reset($user, 'asal')->assertSessionHasErrors(['email' => self::TIDAK_VALID]);
    }

    public function test_password_pendek_atau_konfirmasi_beda_ditolak(): void
    {
        $this->layananKebocoran();
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->reset($user, $token, 'tujuh77')
            ->assertSessionHasErrors(['password' => 'Password minimal 8 karakter.']);
        $this->reset($user, $token, self::BARU, 'beda-sama-sekali')
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_yang_pernah_bocor_ditolak(): void
    {
        $this->layananKebocoran(substr(strtoupper(sha1('password123')), 5).':9999');
        $user = User::factory()->create();

        $this->reset($user, Password::createToken($user), 'password123')
            ->assertSessionHasErrors(['password' => 'Password ini pernah bocor. Gunakan password lain.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_layanan_cek_kebocoran_mati_tidak_menghalangi_reset(): void
    {
        $this->layananKebocoran(status: 500);
        $user = User::factory()->create();

        $this->reset($user, Password::createToken($user))->assertRedirect('/login');

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
        $verifier = app(UncompromisedVerifier::class);
        $this->assertSame(5, (new \ReflectionProperty($verifier, 'timeout'))->getValue($verifier));
    }

    public function test_halaman_reset_tidak_membocorkan_token(): void
    {
        $res = $this->get('/reset-password/abc123?email=rina@heavenscent.id')->assertOk();

        $res->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $res->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertSee('value="abc123"', false)
            ->assertSee('value="rina@heavenscent.id"', false);
    }

    public function test_halaman_reset_tahan_terhadap_query_email_berbentuk_array(): void
    {
        $this->get('/reset-password/abc123?email[]=x')->assertOk();
    }

    public function test_user_yang_sudah_login_diarahkan_ke_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/reset-password/x')->assertRedirect('/');
    }

    public function test_permintaan_reset_keenam_per_ip_ditolak(): void
    {
        $this->layananKebocoran();
        for ($i = 0; $i < 5; $i++) {
            $this->reset('orang@heavenscent.id', 'asal');
        }

        $this->reset('orang@heavenscent.id', 'asal')->assertSessionHasErrors('email');

        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('email'));
    }
}
