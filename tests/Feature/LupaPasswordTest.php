<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LupaPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const PESAN = 'Jika email terdaftar, link reset sudah dikirim.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutDefer();
    }

    private function minta(mixed $email)
    {
        return $this->post('/lupa-password', ['email' => $email]);
    }

    public function test_halaman_login_punya_link_lupa_password(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('password.request'), false);
    }

    public function test_halaman_lupa_password_bisa_dibuka(): void
    {
        $this->get('/lupa-password')->assertOk()->assertSee('name="email"', false);
    }

    public function test_pesan_sama_untuk_email_terdaftar_dan_tidak(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'rina@heavenscent.id']);

        foreach (['rina@heavenscent.id', 'tidakada@heavenscent.id'] as $email) {
            $this->minta($email)
                ->assertSessionHas('status', self::PESAN)
                ->assertSessionHasNoErrors();
        }

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_link_memakai_app_url_bukan_header_host(): void
    {
        Notification::fake();
        config(['app.url' => 'https://sc.test']);
        $user = User::factory()->create();

        $this->post('http://jahat.test/lupa-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            $html = (string) $n->toMail($user)->render();

            return str_contains($html, 'https://sc.test/reset-password/'.$n->token)
                && ! str_contains($html, 'jahat.test')
                && str_contains($html, '30 menit');
        });
    }

    public function test_email_tidak_berformat_email_ditolak(): void
    {
        Notification::fake();

        foreach (['abc', ['x']] as $email) {
            $this->minta($email)->assertSessionHasErrors(['email' => 'Masukkan alamat email yang valid.']);
        }

        Notification::assertNothingSent();
    }

    public function test_huruf_besar_kecil_email_tidak_berpengaruh(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'Rina@heavenscent.id']);

        $this->minta('rina@HEAVENSCENT.id');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_permintaan_ulang_dalam_60_detik_tidak_mengirim_lagi(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->minta($user->email);
        $this->minta($user->email)->assertSessionHas('status', self::PESAN);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_gagal_kirim_email_tetap_menampilkan_pesan_yang_sama(): void
    {
        $user = User::factory()->create();
        $dicoba = false;
        Event::listen(MessageSending::class, function () use (&$dicoba) {
            $dicoba = true;
            throw new \RuntimeException('smtp mati');
        });

        $this->minta($user->email)->assertRedirect()->assertSessionHas('status', self::PESAN);

        $this->assertTrue($dicoba);
    }

    public function test_production_dengan_mailer_log_tidak_membuat_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->withoutMiddleware();
        $this->app->detectEnvironment(fn () => 'production');
        config(['mail.default' => 'log']);

        $this->minta($user->email)->assertSessionHas('status', self::PESAN);

        $this->assertDatabaseCount('password_reset_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_permintaan_keenam_per_ip_ditolak(): void
    {
        Notification::fake();
        for ($i = 0; $i < 5; $i++) {
            $this->minta("orang{$i}@heavenscent.id");
        }

        $this->minta('lagi@heavenscent.id')->assertSessionHasErrors('email');

        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('email'));
    }
}
