# Lupa Password Lewat Link Email Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** User bisa membuat password baru lewat link yang dikirim ke email, dan percobaan login dibatasi.

**Architecture:** Memakai `Password` broker bawaan Laravel dengan controller, view, dan notifikasi sendiri. Email dikirim lewat `defer()` karena server tidak punya queue worker. `trustProxies` membuat batas per IP memakai IP asli.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Tailwind 4, PHPUnit (SQLite in-memory). Tidak ada paket baru dan tidak ada migrasi.

**Spec:** `docs/superpowers/specs/2026-12-17-lupa-password-design.md`

## Global Constraints

- Teks UI, pesan error, dan isi email berbahasa Indonesia. `APP_LOCALE` adalah `en`, jadi setiap pesan validasi ditulis sebagai pesan kustom.
- Pesan setelah minta link, persis: `Jika email terdaftar, link reset sudah dikirim.`
- Pesan token atau email salah, persis: `Link tidak valid atau kedaluwarsa.`
- Pesan batas percobaan, persis: `Terlalu banyak percobaan. Coba lagi dalam {N} detik.`
- Token berlaku 30 menit, jeda per akun 60 detik.
- Token tidak pernah ditulis ke log.
- Commit tanpa trailer `Co-Authored-By` atau atribusi Claude.
- Semua perintah dijalankan dari worktree `.worktrees/lupa-password`.

## Review Focus

1. Email diketik dengan huruf besar berbeda dari yang tersimpan: link tetap terkirim (PostgreSQL peka huruf). Task 3.
2. SMTP mati: halaman tetap menampilkan pesan yang sama, bukan error 500. Task 3.
3. Layanan pengecekan kebocoran password mati: reset tetap berhasil dan tidak menunggu 30 detik. Task 4.
4. User yang sudah login membuka link reset: diarahkan ke dashboard. Task 4.
5. User meminta link dua kali lalu membuka email yang lama: pesan "Link tidak valid atau kedaluwarsa." Task 4.

---

### Task 1: Siapkan worktree dan percayai proxy internal

**Files:**
- Modify: `bootstrap/app.php` (blok `withMiddleware`)
- Test: `tests/Feature/TrustedProxyTest.php`

**Interfaces:**
- Produces: `request()->ip()` berisi IP klien asli. Dipakai oleh limiter di Task 2, 3, dan 4.

- [ ] **Step 1: Siapkan lingkungan**

```bash
composer install
cp .env.example .env && php artisan key:generate
npm ci && npm run build
php artisan test
```

Expected: seluruh test lulus sebelum ada perubahan. Catat jumlahnya. Jika ada yang gagal, laporkan sebelum lanjut.

- [ ] **Step 2: Tulis test yang gagal**

Di `setUp`, daftarkan route `GET /_proxy` yang mengembalikan `request()->ip().'|'.request()->getHost()`.

```php
public function test_ip_asli_dipakai_saat_request_datang_dari_proxy_privat(): void
{
    $res = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
        ->get('/_proxy', ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Host' => 'jahat.test']);

    $res->assertSee('203.0.113.9|localhost', false);
}

public function test_x_forwarded_for_dari_alamat_publik_diabaikan(): void
{
    $res = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->get('/_proxy', ['X-Forwarded-For' => '203.0.113.9']);

    $res->assertSee('198.51.100.7|', false);
}
```

- [ ] **Step 3: Jalankan**

Run: `php artisan test --filter=TrustedProxyTest`
Expected: test pertama FAIL (IP yang terbaca `172.18.0.5`).

- [ ] **Step 4: Tambahkan `trustProxies` di `bootstrap/app.php`**

`at`: `['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']`. `headers`: hanya `Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO`.

- [ ] **Step 5: Jalankan lagi, lalu commit**

Run: `php artisan test --filter=TrustedProxyTest`
Expected: PASS

```bash
git add bootstrap/app.php tests/Feature/TrustedProxyTest.php
git commit -m "fix(security): percayai X-Forwarded-For hanya dari proxy privat"
```

### Task 2: Batasi percobaan login

**Files:**
- Modify: `app/Http/Controllers/Auth/LoginController.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php:39`
- Test: `tests/Feature/LoginThrottleTest.php`

**Interfaces:**
- Produces: di `AppServiceProvider`, method privat `batasiPerIp(string $nama, int $perMenit): void` yang mendaftarkan `RateLimiter::for($nama, …)` per IP dengan respons `back()->withErrors(['email' => "Terlalu banyak percobaan. Coba lagi dalam {$headers['Retry-After']} detik."])->withInput($request->only('email'))`. Dipakai Task 3 dan 4.

- [ ] **Step 1: Tulis test yang gagal**

User dibuat dengan `User::factory()->create()` (password factory: `password`).

- `test_percobaan_keenam_ditolak`: 5 kali `POST /login` dengan password salah, lalu yang ke-6 dengan password **benar** → `assertGuest()`, error `email` diawali `Terlalu banyak percobaan.`.
- `test_hitungan_per_email_direset_saat_berhasil`: 4 kali salah, 1 kali benar, logout, 4 kali salah, 1 kali benar → `assertAuthenticated()`.
- `test_email_lain_dari_ip_sama_tidak_ikut_terkunci`: setelah user A terkunci, user B bisa login.
- `test_dua_puluh_satu_percobaan_per_ip_ditolak`: 20 kali `POST /login` dengan 20 email berbeda, lalu user valid → `assertGuest()`.
- `test_kunci_terbuka_setelah_satu_menit`: setelah terkunci, `$this->travel(61)->seconds()`, password benar → `assertAuthenticated()`.

- [ ] **Step 2: Jalankan**

Run: `php artisan test --filter=LoginThrottleTest`
Expected: FAIL (user masih bisa login setelah 5 kali salah).

- [ ] **Step 3: Implementasi**

- `LoginController::login`: `RateLimiter` dengan kunci `'login:'.Str::lower($email).'|'.$request->ip()`, batas 5, decay 60 detik. Cek sebelum `Auth::attempt`, `hit` saat gagal, `clear` saat berhasil.
- `AppServiceProvider::boot`: `$this->batasiPerIp('login', 20);`
- `routes/web.php`: `->middleware('throttle:login')` pada `POST login`.

- [ ] **Step 4: Jalankan lagi, lalu commit**

Run: `php artisan test --filter=LoginThrottleTest`
Expected: PASS

```bash
git add app/Http/Controllers/Auth/LoginController.php app/Providers/AppServiceProvider.php routes/web.php tests/Feature/LoginThrottleTest.php
git commit -m "feat(auth): batasi percobaan login"
```

### Task 3: Minta link reset

**Files:**
- Create: `app/Http/Controllers/Auth/LupaPasswordController.php`, `app/Notifications/ResetPasswordNotification.php`, `resources/views/components/auth-card.blade.php`, `resources/views/auth/lupa-password.blade.php`, `resources/views/emails/reset-password.blade.php`
- Modify: `routes/web.php`, `app/Providers/AppServiceProvider.php`, `app/Models/User.php`, `config/auth.php` (`expire` 60 menjadi 30), `resources/views/auth/login.blade.php`
- Test: `tests/Feature/LupaPasswordTest.php`

**Interfaces:**
- Consumes: `batasiPerIp()` dari Task 2.
- Produces:
  - Route grup `guest`: `GET lupa-password` (`password.request`, `create(): View`), `POST lupa-password` (`password.email`, `store(Request): RedirectResponse`, `throttle:lupa-password`, 5 per menit).
  - `ResetPasswordNotification extends Illuminate\Auth\Notifications\ResetPassword` (properti `$token`), meng-override `buildMailMessage($url)`.
  - Komponen `<x-auth-card title="…" subtitle="…">` berisi kerangka halaman tamu.
  - Route `password.reset` belum ada sampai Task 4, jadi daftarkan sekarang `GET reset-password/{token}` yang mengembalikan `abort(404)`; Task 4 menggantinya.

- [ ] **Step 1: Tulis test yang gagal**

`setUp`: `$this->withoutVite(); $this->withoutDefer();`. `Notification::fake()` dipanggil di tiap test yang butuh (baris pertama kedua contoh di bawah), bukan di `setUp`, karena test gagal kirim memerlukan pengiriman asli.

```php
public function test_pesan_sama_untuk_email_terdaftar_dan_tidak(): void
{
    Notification::fake();
    $user = User::factory()->create(['email' => 'rina@heavenscent.id']);

    foreach (['rina@heavenscent.id', 'tidakada@heavenscent.id'] as $email) {
        $this->post('/lupa-password', ['email' => $email])
            ->assertSessionHas('status', 'Jika email terdaftar, link reset sudah dikirim.')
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
```

Test lain di file yang sama:

- `test_email_tidak_berformat_email_ditolak`: `email=abc` dan `email[]=x` → error `email` (`Masukkan alamat email yang valid.`), tidak ada notifikasi.
- `test_huruf_besar_kecil_email_tidak_berpengaruh`: tersimpan `Rina@heavenscent.id`, kirim `rina@HEAVENSCENT.id` → notifikasi terkirim.
- `test_permintaan_ulang_dalam_60_detik_tidak_mengirim_lagi`: dua `POST` → `assertSentToTimes($user, ResetPasswordNotification::class, 1)`, pesan status tetap sama.
- `test_gagal_kirim_email_tetap_menampilkan_pesan_yang_sama`: tidak memanggil `Notification::fake()`; `Event::listen(MessageSending::class, fn () => throw new \RuntimeException('smtp mati'))` → `assertRedirect()`, status sama.
- `test_production_dengan_mailer_log_tidak_membuat_token`: `$this->withoutMiddleware()`, `$this->app->detectEnvironment(fn () => 'production')`, `config(['mail.default' => 'log'])` → `assertDatabaseCount('password_reset_tokens', 0)`, tidak ada notifikasi, status sama.
- `test_permintaan_keenam_per_ip_ditolak`: 5 `POST` lalu yang ke-6 → error `email` diawali `Terlalu banyak percobaan.`.
- `test_halaman_login_punya_link_lupa_password`: `GET /login` `assertSee(route('password.request'), false)`.

- [ ] **Step 2: Jalankan**

Run: `php artisan test --filter=LupaPasswordTest`
Expected: FAIL (route belum ada).

- [ ] **Step 3: Implementasi**

- `store()`: validasi `required|string|email`. Jika `app()->isProduction()` dan `config('mail.default')` ada di `['log', 'array']`, tulis `Log::warning` dan lewati pengiriman. Selain itu, di dalam `defer()` panggil `Password::sendResetLink` dibungkus `try/catch (\Throwable)` yang memanggil `report()`. Selalu `back()->with('status', …)`.
- Pencarian email tanpa peka huruf: kirim kredensial `['email' => fn ($q) => $q->whereRaw('lower(email) = ?', [Str::lower($email)])]`.
- `User::sendPasswordResetNotification($token): void`: `Log::info('Permintaan reset password', ['user_id' => $this->id, 'ip' => request()->ip()])`, lalu `notify(new ResetPasswordNotification($token))`.
- `AppServiceProvider::boot`: `ResetPassword::createUrlUsing` yang mengembalikan `rtrim(config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)`; dan `$this->batasiPerIp('lupa-password', 5);`.
- `ResetPasswordNotification::buildMailMessage($url)`: subject `Reset password Heaven Scent`, view `emails.reset-password` dengan `url` dan `menit`. Isi email: sapaan, tombol "Buat password baru", URL sebagai teks, masa berlaku, dan "abaikan jika Anda tidak memintanya". CSS inline.
- `auth-card`: ambil `<head>`, tombol tema, kartu, kop logo, dan footer dari `login.blade.php`. `login.blade.php` tidak direfactor.
- `login.blade.php`: link "Lupa password?" di baris "Ingat saya" (rata kanan), dan kotak sukses untuk `session('status')` di atas form.

- [ ] **Step 4: Jalankan lagi, lalu commit**

Run: `php artisan test --filter=LupaPasswordTest`
Expected: PASS

```bash
git add app routes config resources tests
git commit -m "feat(auth): kirim link reset password lewat email"
```

### Task 4: Buat password baru dari link

**Files:**
- Create: `app/Http/Controllers/Auth/ResetPasswordController.php`, `app/Notifications/PasswordDigantiNotification.php`, `resources/views/auth/reset-password.blade.php`, `resources/views/emails/password-diganti.blade.php`
- Modify: `routes/web.php` (ganti stub `password.reset`), `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/ResetPasswordTest.php`

**Interfaces:**
- Consumes: `ResetPasswordNotification::$token`, `<x-auth-card>`, `batasiPerIp()`.
- Produces: `GET reset-password/{token}` (`password.reset`, `create(Request, string $token): Response`), `POST reset-password` (`password.update`, `store(Request): RedirectResponse`, `throttle:reset-password`, 5 per menit), keduanya `guest`.

- [ ] **Step 1: Tulis test yang gagal**

`setUp`: `$this->withoutVite(); $this->withoutDefer(); Notification::fake(); Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);`. Token diambil dengan `Password::createToken($user)`.

```php
public function test_reset_berhasil_membatalkan_sesi_dan_ingat_saya(): void
{
    $user = User::factory()->create(['remember_token' => 'token-lama']);
    DB::table('sessions')->insert(['id' => 'lama', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->post('/reset-password', [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'kebun-melati-pagi-17',
        'password_confirmation' => 'kebun-melati-pagi-17',
    ])->assertRedirect('/login')
        ->assertSessionHas('status', 'Password berhasil diganti. Silakan login dengan password baru.');

    $this->assertTrue(Hash::check('kebun-melati-pagi-17', $user->fresh()->password));
    $this->assertNotSame('token-lama', $user->fresh()->remember_token);
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    Notification::assertSentTo($user, PasswordDigantiNotification::class);
}
```

Test lain di file yang sama:

- `test_token_tidak_bisa_dipakai_dua_kali`
- `test_token_kedaluwarsa_setelah_30_menit`: `$this->travel(31)->minutes()`.
- `test_link_lama_ditolak_setelah_minta_link_baru`: buat token A, `travel(61)->seconds()`, buat token B, pakai A.
- `test_email_tidak_dikenal_dan_token_salah_memberi_pesan_sama`: keduanya error `email` = `Link tidak valid atau kedaluwarsa.`.
- `test_password_lemah_ditolak`: 7 karakter → `Password minimal 8 karakter.`; konfirmasi beda → `Konfirmasi password tidak sama.`; `Http::fake` mengembalikan suffix SHA-1 dari `password123` → `Password ini pernah bocor. Gunakan password lain.`. Password lama tidak berubah. Buat fake ini di test tersebut **sebelum** ada fake lain untuk URL yang sama (fake pertama yang cocok dipakai), jadi pindahkan fake kosong dari `setUp` ke helper.
- `test_layanan_cek_kebocoran_mati_tidak_menghalangi_reset`: fake status 500 → berhasil. Juga assert properti `timeout` pada `app(UncompromisedVerifier::class)` bernilai `5` (lewat `ReflectionProperty`).
- `test_halaman_reset_tidak_bocorkan_token`: `GET` → header `Referrer-Policy` = `no-referrer`, `Cache-Control` mengandung `no-store`, dan HTML memuat `<meta name="referrer" content="no-referrer">`.
- `test_user_yang_sudah_login_diarahkan_ke_dashboard`: `actingAs($user)->get('/reset-password/x')->assertRedirect('/')`.

- [ ] **Step 2: Jalankan**

Run: `php artisan test --filter=ResetPasswordTest`
Expected: FAIL.

- [ ] **Step 3: Implementasi**

- `create()`: view `auth.reset-password` dengan `token` dan `email` (dari query), dua header di atas. Header dan meta keduanya wajib, karena `docker/nginx/default.conf` menambah `Referrer-Policy` sendiri yang menimpa header aplikasi; meta tetap berlaku. `auth-card` perlu slot `head` untuk meta.
- `store()`: validasi `token` required, `email` required email, `password` `['required', 'confirmed', Password::min(8)->uncompromised()]` dengan kunci pesan `password.min`, `password.confirmed`, `password.uncompromised`. Alias salah satu dari dua class bernama `Password` (rule dan facade).
- Callback `Password::reset`: `forceFill(['password' => $password])` (cast `hashed` yang meng-hash), `setRememberToken(Str::random(60))`, `save()`, hapus baris `sessions` milik user (`config('session.table')`), `event(new PasswordReset($user))`, `Log::info('Password direset', ['user_id' => …, 'ip' => …])`, lalu `defer()` notifikasi `PasswordDigantiNotification` dibungkus `try/catch` + `report()`.
- Status selain `Password::PASSWORD_RESET`: `back()->withErrors(['email' => 'Link tidak valid atau kedaluwarsa.'])->withInput($request->only('email'))`.
- `PasswordDigantiNotification`: channel `mail`, subject `Password Anda telah diganti`, isi: password akun baru saja diganti, hubungi admin jika bukan Anda. Tanpa token atau password.
- `AppServiceProvider::register`: `$this->app->extend(UncompromisedVerifier::class, …)` mengembalikan `new NotPwnedVerifier($app[\Illuminate\Http\Client\Factory::class], 5)`. Pakai `extend`, bukan `singleton`, karena provider validasi bersifat deferred dan akan menimpa binding biasa.
- `AppServiceProvider::boot`: `$this->batasiPerIp('reset-password', 5);`

- [ ] **Step 4: Jalankan lagi, lalu commit**

Run: `php artisan test --filter=ResetPasswordTest`
Expected: PASS

```bash
git add app routes resources tests
git commit -m "feat(auth): buat password baru dari link reset"
```

### Task 5: Dokumentasi, contoh env, dan verifikasi akhir

**Files:**
- Modify: `.env.production.example`, `DEPLOY.md`, `DOKUMENTASI_FLOW_BISNIS.md` (section 6)

- [ ] **Step 1: Perbarui `.env.production.example`**

`MAIL_MAILER=smtp`, dengan `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD` kosong untuk diisi, `MAIL_FROM_ADDRESS` berdomain perusahaan.

- [ ] **Step 2: Tulis dokumentasi**

`DEPLOY.md`: bagian "Email (lupa password)" berisi isi spec "Syarat di server". `DOKUMENTASI_FLOW_BISNIS.md` section 6: alur lupa password dan angka batas percobaan.

- [ ] **Step 3: Verifikasi**

```bash
vendor/bin/pint --dirty
npm run build
php artisan test
```

Expected: semua lulus, jumlahnya sama dengan Task 1 ditambah test baru.

- [ ] **Step 4: Cek di browser**

`php artisan serve` dengan `MAIL_MAILER=log`: minta link, ambil URL dari `storage/logs/laravel.log`, ganti password, login. Cek mode terang dan gelap.

- [ ] **Step 5: Commit**

```bash
git add .env.production.example DEPLOY.md DOKUMENTASI_FLOW_BISNIS.md app tests
git commit -m "docs: lupa password dan konfigurasi email"
```
