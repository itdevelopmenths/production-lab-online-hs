<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordDigantiNotification;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class GantiPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const BARU = 'kebun-melati-pagi-17';

    /** Jawaban palsu layanan cek kebocoran; test yang butuh jawaban lain mengubah dua properti ini. */
    private string $jawabanBocor = '';

    private int $statusBocor = 200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutDefer();
        Http::fake(['api.pwnedpasswords.com/*' => fn () => Http::response($this->jawabanBocor, $this->statusBocor)]);
    }

    private function ganti(User $user, array $data = [])
    {
        return $this->actingAs($user)->from(route('dashboard'))->put('/akun/password', $data + [
            'current_password' => 'password',
            'password' => self::BARU,
            'password_confirmation' => self::BARU,
        ]);
    }

    public function test_modal_ganti_password_punya_link_lupa_password(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="form-ganti-password"', false)
            ->assertSee('href="'.route('password.request').'"', false)
            ->assertSee('Lupa password lama?');
    }

    public function test_halaman_lupa_password_untuk_user_login_kembali_ke_halaman_asal(): void
    {
        $user = User::factory()->create();
        $asal = url('/halaman-asal');

        $this->actingAs($user)->from($asal)->get(route('password.request'))
            ->assertOk()
            ->assertSee('href="'.$asal.'"', false)
            ->assertSee('value="'.$user->email.'"', false);

        // Setelah kirim email, "halaman sebelumnya" adalah halaman ini sendiri; tujuan kembali tidak boleh berubah.
        $this->actingAs($user)->from(route('password.request'))->get(route('password.request'))
            ->assertSee('href="'.$asal.'"', false);
    }

    public function test_halaman_lupa_password_menolak_asal_dari_domain_lain(): void
    {
        $this->actingAs(User::factory()->create())->from('https://jahat.example/x')->get(route('password.request'))
            ->assertOk()
            ->assertDontSee('jahat.example')
            ->assertSee('href="'.route('dashboard').'"', false);
    }

    public function test_halaman_lupa_password_untuk_tamu_kembali_ke_login(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('Kembali ke halaman masuk');
    }

    public function test_user_yang_sedang_login_bisa_minta_link_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('password.request'))->assertOk();
        $this->actingAs($user)->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_reset_lewat_link_saat_masih_login_ikut_mengeluarkan_perangkat_ini(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->actingAs($user)->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => self::BARU,
            'password_confirmation' => self::BARU,
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
    }

    public function test_berhasil_ganti_password_dan_membatalkan_sesi_lain(): void
    {
        Notification::fake();
        $user = User::factory()->create(['remember_token' => 'token-lama']);
        DB::table('sessions')->insert(['id' => 'perangkat-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->ganti($user)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Password berhasil diganti.');

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
        $this->assertNotSame('token-lama', $user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'perangkat-lain']);
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertOk();
        Notification::assertSentTo($user, PasswordDigantiNotification::class, function ($n) use ($user) {
            return str_contains((string) $n->toMail($user)->render(), 'lewat halaman ganti password');
        });
    }

    public function test_password_baru_sama_dengan_lama_ditolak(): void
    {
        $user = User::factory()->create();

        $this->ganti($user, ['password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors(['password' => 'Password baru harus berbeda dari password lama.']);
    }

    public function test_dua_user_dari_ip_sama_tidak_berbagi_batas(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        for ($i = 0; $i < 5; $i++) {
            $this->ganti($a, ['current_password' => 'salah']);
        }

        $this->ganti($a)->assertSessionHasErrors('current_password');
        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('current_password'));

        $this->ganti($b)->assertSessionHasNoErrors();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->put('/akun/password', [])->assertRedirect(route('login'));
    }

    public function test_semua_peran_punya_modal_di_layout(): void
    {
        $this->seed();

        foreach (['manager', 'purchasing', 'gudang', 'operasional', 'fulfillment'] as $peran) {
            $user = User::where('email', "{$peran}@heavenscent.id")->firstOrFail();
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('id="form-ganti-password"', false);
        }
    }

    public function test_modal_memakai_atribut_password_manager(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('autocomplete="new-password"', false);
    }

    public function test_password_lama_salah_ditolak(): void
    {
        $user = User::factory()->create();

        $this->ganti($user, ['current_password' => 'salah'])
            ->assertSessionHasErrors(['current_password' => 'Password lama salah.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_lama_kosong_ditolak(): void
    {
        $this->ganti(User::factory()->create(), ['current_password' => ''])
            ->assertSessionHasErrors(['current_password' => 'Password lama wajib diisi.']);
    }

    public function test_password_pendek_dan_konfirmasi_beda_ditolak(): void
    {
        $user = User::factory()->create();

        $this->ganti($user, ['password' => 'tujuh77', 'password_confirmation' => 'tujuh77'])
            ->assertSessionHasErrors(['password' => 'Password minimal 8 karakter.']);
        $this->ganti($user, ['password_confirmation' => 'beda-sama-sekali'])
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);
    }

    public function test_password_yang_pernah_bocor_ditolak(): void
    {
        $this->jawabanBocor = substr(strtoupper(sha1('password123')), 5).':9999';
        $user = User::factory()->create();

        $this->ganti($user, ['password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertSessionHasErrors(['password' => 'Password ini pernah bocor. Gunakan password lain.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_layanan_cek_kebocoran_mati_tidak_menghalangi(): void
    {
        $this->statusBocor = 500;
        $user = User::factory()->create();

        $this->ganti($user)->assertSessionHas('success');

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
    }

    public function test_smtp_mati_tetap_berhasil(): void
    {
        $user = User::factory()->create();
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('smtp mati'));

        $this->ganti($user)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check(self::BARU, $user->fresh()->password));
    }

    public function test_menu_user_punya_item_ganti_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertSee("\$dispatch('buka-ganti-password')", false)
            ->assertSee('Ganti password');
    }

    public function test_modal_terbuka_lagi_setelah_validasi_gagal(): void
    {
        $user = User::factory()->create();

        $this->ganti($user, ['current_password' => 'salah', '_form' => 'ganti-password'])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertSee('gantiPasswordOpen: true', false)
            ->assertSee('Password lama salah.')
            ->assertDontSee('Terdapat Kesalahan Input');
    }

    public function test_modal_tertutup_bila_tidak_ada_error(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertSee('gantiPasswordOpen: false', false);
    }

    public function test_cookie_ingat_saya_perangkat_ini_diperbarui(): void
    {
        $user = User::factory()->create();
        $nama = Auth::guard()->getRecallerName();

        $cookie = $this->withCookie($nama, 'lama')->ganti($user)->getCookie($nama);

        $this->assertNotNull($cookie, 'cookie ingat saya baru harus dikirim');
        $this->assertStringStartsWith($user->id.'|'.$user->fresh()->remember_token.'|', $cookie->getValue());
    }

    public function test_tanpa_cookie_ingat_saya_tidak_dibuat_cookie_baru(): void
    {
        $user = User::factory()->create();

        $this->ganti($user)->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public function test_dengan_driver_database_hanya_sesi_saat_ini_yang_tersisa(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'perangkat-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->ganti($user)->assertSessionHas('success');

        $this->assertSame([session()->getId()], DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all());
    }
}
