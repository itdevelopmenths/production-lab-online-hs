# Ganti Password (User yang Login) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** User yang sedang login bisa mengganti passwordnya sendiri lewat halaman `/akun/password` yang dibuka dari menu user.

**Architecture:** Satu controller kecil, satu view, dua route di grup `auth`, dan satu limiter per user. Aturan password, penghapusan sesi, dan email pemberitahuan memakai ulang pola dari fitur lupa password. `PasswordDigantiNotification` mendapat parameter cara supaya kalimat emailnya sesuai.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Tailwind 4, PHPUnit (SQLite in-memory). Tanpa paket baru dan tanpa migrasi.

**Spec:** `docs/superpowers/specs/2026-12-18-ganti-password-design.md`

## Global Constraints

- Teks UI, pesan error, dan isi email berbahasa Indonesia. `APP_LOCALE` adalah `en`, jadi setiap pesan validasi ditulis sebagai pesan kustom.
- Route: `akun.password.edit` = `GET /akun/password`, `akun.password.update` = `PUT /akun/password`, keduanya di grup `auth`, tanpa izin khusus dan tanpa entri `PermissionCatalogService`.
- Password baru: `Password::min(8)->uncompromised()`, `confirmed`, `different:current_password`.
- Batas: 5 permintaan per menit per user (kunci id user, bukan IP). Pesan: `Terlalu banyak percobaan. Coba lagi dalam {N} detik.`
- Pesan sukses persis: `Password berhasil diganti.`
- Kalimat email ganti password lewat halaman ini memuat `lewat halaman ganti password`. Bawaan notifikasi tetap `lewat link reset`.
- Panggil `defer` sebagai `use function Illuminate\Support\defer;` (ekstensi Swoole lokal punya `defer()` global yang menimpa helper Laravel).
- Penghapusan sesi hanya berlaku untuk `SESSION_DRIVER=database`.
- Commit tanpa trailer `Co-Authored-By` atau atribusi Claude.
- Suite penuh: `php -d memory_limit=1G vendor/bin/phpunit` (CLI 128M membuat dompdf kehabisan memori). Baseline `main` di `49f6c15`: 1414 test, 1402 lulus, 12 dilewati.
- Semua perintah dijalankan dari worktree `.worktrees/ganti-password`.

## Review Focus

1. Layanan cek kebocoran password mati: ganti password tetap berhasil. Task 2.
2. SMTP mati saat mengirim email pemberitahuan: tetap redirect sukses, bukan 500. Task 2.
3. Dua user dari IP yang sama tidak berbagi batas percobaan. Task 2.
4. Password baru sama dengan password lama ditolak dengan pesan jelas. Task 2.
5. Tamu yang membuka `/akun/password` diarahkan ke login. Task 2.

---

### Task 1: Siapkan worktree dan parameter cara pada notifikasi

**Files:**
- Modify: `app/Notifications/PasswordDigantiNotification.php`, `resources/views/emails/password-diganti.blade.php`
- Test: `tests/Feature/PasswordDigantiNotificationTest.php`

**Interfaces:**
- Produces: `new PasswordDigantiNotification(public readonly string $cara = 'lewat link reset')`. View `emails.password-diganti` menerima `nama` dan `cara`. Dipakai Task 2.

- [ ] **Step 1: Siapkan lingkungan**

```bash
composer install
cp .env.example .env && php artisan key:generate
npm ci && npm run build
```

Expected: semua perintah selesai tanpa error.

- [ ] **Step 2: Tulis test yang gagal**

`User::factory()->make(['name' => 'Rina'])` sebagai notifiable.

```php
public function test_bawaan_menyebut_link_reset(): void
{
    $html = (string) (new PasswordDigantiNotification)->toMail($this->user)->render();

    $this->assertStringContainsString('baru saja diganti lewat link reset', $html);
}

public function test_cara_kustom_masuk_ke_kalimat_email(): void
{
    $html = (string) (new PasswordDigantiNotification('lewat halaman ganti password'))->toMail($this->user)->render();

    $this->assertStringContainsString('baru saja diganti lewat halaman ganti password', $html);
    $this->assertStringNotContainsString('link reset', $html);
}
```

- [ ] **Step 3: Jalankan**

Run: `php artisan test --filter=PasswordDigantiNotificationTest`
Expected: `test_cara_kustom_masuk_ke_kalimat_email` FAIL (kalimat masih memuat `link reset`).

- [ ] **Step 4: Implementasi**

Tambah parameter konstruktor `cara` pada notifikasi, teruskan ke view, dan ganti kalimat di view menjadi `Password akun Heaven Scent Anda baru saja diganti {{ $cara }}.`

- [ ] **Step 5: Jalankan lagi, lalu commit**

Run: `php artisan test --filter="PasswordDigantiNotificationTest|ResetPasswordTest"`
Expected: PASS (`ResetPasswordTest` memastikan fitur lupa password tidak berubah).

```bash
git add app/Notifications/PasswordDigantiNotification.php resources/views/emails/password-diganti.blade.php tests/Feature/PasswordDigantiNotificationTest.php
git commit -m "feat(auth): notifikasi password diganti menerima parameter cara"
```

### Task 2: Halaman dan aksi ganti password

**Files:**
- Create: `app/Http/Controllers/AkunPasswordController.php`, `resources/views/akun/password.blade.php`
- Modify: `routes/web.php` (grup `auth`), `app/Providers/AppServiceProvider.php` (limiter, di samping `batasiPerIp`)
- Test: `tests/Feature/GantiPasswordTest.php`

**Interfaces:**
- Consumes: `PasswordDigantiNotification(string $cara)` dari Task 1; aturan dan pola dari `ResetPasswordController` (`gantiPassword`, `Illuminate\Validation\Rules\Password`).
- Produces:
  - `AkunPasswordController::edit(): View` dan `update(Request $request): RedirectResponse`.
  - Limiter bernama `ganti-password`: `Limit::perMinute(5)->by('user:'.$request->user()->id)`, respons `back()->withErrors(['current_password' => "Terlalu banyak percobaan. Coba lagi dalam {N} detik."])`.
  - Route `akun.password.edit` dan `akun.password.update` (`->middleware('throttle:ganti-password')`).

- [ ] **Step 1: Tulis test yang gagal**

`setUp`: `$this->withoutVite(); $this->withoutDefer(); Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);`. Helper `ganti(User $u, array $data = [])` memanggil `actingAs($u)->put('/akun/password', $data + ['current_password' => 'password', 'password' => 'kebun-melati-pagi-17', 'password_confirmation' => 'kebun-melati-pagi-17'])`. User dari `User::factory()` (password factory: `password`).

```php
public function test_berhasil_ganti_password_dan_membatalkan_sesi_lain(): void
{
    Notification::fake();
    $user = User::factory()->create(['remember_token' => 'token-lama']);
    DB::table('sessions')->insert(['id' => 'perangkat-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->ganti($user)
        ->assertRedirect(route('akun.password.edit'))
        ->assertSessionHas('success', 'Password berhasil diganti.');

    $this->assertTrue(Hash::check('kebun-melati-pagi-17', $user->fresh()->password));
    $this->assertNotSame('token-lama', $user->fresh()->remember_token);
    $this->assertDatabaseMissing('sessions', ['id' => 'perangkat-lain']);
    $this->assertAuthenticatedAs($user);
    $this->get(route('akun.password.edit'))->assertOk();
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
```

Test lain di file yang sama:

- `test_tamu_diarahkan_ke_login`: `get('/akun/password')` dan `put('/akun/password')` → `assertRedirect(route('login'))`.
- `test_semua_peran_bisa_membuka_halaman`: untuk tiap `manager`, `purchasing`, `gudang`, `operasional`, `fulfillment` (`$this->seed()` lalu `User::where('email', "$peran@heavenscent.id")`) → `get('/akun/password')->assertOk()`.
- `test_halaman_memakai_atribut_password_manager`: `assertSee('autocomplete="current-password"', false)` dan `assertSee('autocomplete="new-password"', false)`.
- `test_password_lama_salah_ditolak`: error `current_password` = `Password lama salah.`, password tidak berubah.
- `test_password_lama_kosong_ditolak`: error `current_password` = `Password lama wajib diisi.`.
- `test_password_pendek_dan_konfirmasi_beda_ditolak`: `Password minimal 8 karakter.` dan `Konfirmasi password tidak sama.`.
- `test_password_yang_pernah_bocor_ditolak`: `Http::fake` dengan suffix SHA-1 `password123` + `:9999` (dipasang sebelum fake lain) → `Password ini pernah bocor. Gunakan password lain.`.
- `test_layanan_cek_kebocoran_mati_tidak_menghalangi`: `Http::fake` status 500 → berhasil, password berubah.
- `test_smtp_mati_tetap_berhasil`: tanpa `Notification::fake()`; `Event::listen(MessageSending::class, fn () => throw new \RuntimeException('smtp mati'))` → `assertRedirect(route('akun.password.edit'))`, `assertSessionHas('success')`, password berubah.

- [ ] **Step 2: Jalankan**

Run: `php artisan test --filter=GantiPasswordTest`
Expected: FAIL (route belum ada).

- [ ] **Step 3: Implementasi**

- `AkunPasswordController::edit()`: `view('akun.password')`.
- `update()`: validasi seperti Global Constraints, dengan pesan kustom: `current_password.required` = `Password lama wajib diisi.`, `current_password.current_password` = `Password lama salah.`, `password.required` = `Password baru wajib diisi.`, `password.string` = `Password baru tidak valid.`, `password.min` = `Password minimal 8 karakter.`, `password.confirmed` = `Konfirmasi password tidak sama.`, `password.different` = `Password baru harus berbeda dari password lama.`, `password.uncompromised` = `Password ini pernah bocor. Gunakan password lain.`.
- Setelah valid: `forceFill(['password' => …])` (cast `hashed` di model), `setRememberToken(Str::random(60))`, `save()`, `$request->session()->regenerate()`, hapus baris `config('session.table', 'sessions')` milik user dengan `id != $request->session()->getId()`, `Log::info('Password diganti', ['user_id' => …, 'ip' => $request->ip()])`, lalu `defer` (dibungkus `try/catch` + `report()`) mengirim `new PasswordDigantiNotification('lewat halaman ganti password')`. Redirect ke `akun.password.edit` dengan `success` = `Password berhasil diganti.`.
- `AppServiceProvider::boot`: daftarkan limiter `ganti-password` seperti Interfaces.
- `routes/web.php`: di grup `auth`, `GET akun/password` dan `PUT akun/password` (`->middleware('throttle:ganti-password')`).
- `akun/password.blade.php`: `<x-app-layout title="Ganti Password">` dengan `<x-page-header>` (breadcrumb `Akun › Ganti password`), `<x-card>` berisi form `PUT` dan tiga `<x-form-field>` + `<x-input type="password" variant="seamless">`. Bentuk mengikuti `resources/views/users/create.blade.php` dan `resources/views/divisi/create.blade.php`. Atribut `autocomplete`: `current-password` untuk password lama, `new-password` untuk dua isian lainnya. Tombol "Simpan password". Pesan sukses dan error ditampilkan oleh `app-layout`.

- [ ] **Step 4: Jalankan lagi, lalu commit**

Run: `php artisan test --filter="GantiPasswordTest|LupaPasswordTest|ResetPasswordTest"`
Expected: PASS

```bash
git add app routes resources tests
git commit -m "feat(akun): halaman ganti password untuk user yang login"
```

### Task 3: Item menu, dokumentasi, dan verifikasi akhir

**Files:**
- Modify: `resources/views/components/app-layout.blade.php` (menu user, tepat di atas form `logout`), `DOKUMENTASI_FLOW_BISNIS.md` (section 6, subbagian "Lupa Password & Batas Percobaan Login")
- Test: `tests/Feature/GantiPasswordTest.php` (tambah satu test)

**Interfaces:**
- Consumes: route `akun.password.edit` dari Task 2.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_menu_user_punya_item_ganti_password(): void
{
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('akun.password.edit'))
        ->assertSee('href="'.route('akun.password.edit').'"', false)
        ->assertSee('Ganti password');
}
```

- [ ] **Step 2: Jalankan**

Run: `php artisan test --filter=test_menu_user_punya_item_ganti_password`
Expected: FAIL (layout belum punya item).

- [ ] **Step 3: Implementasi**

Tambah `<a href="{{ route('akun.password.edit') }}">` bertuliskan `Ganti password` di dropdown menu user, di atas form `logout`, dengan kelas dan ikon kunci mengikuti item `QA Clock` di blok yang sama.

- [ ] **Step 4: Tulis dokumentasi**

Di `DOKUMENTASI_FLOW_BISNIS.md`, subbagian yang sama: satu poin "User yang sedang login mengganti password lewat menu user, pilihan Ganti password. Password lama wajib diisi. Setelah berhasil, sesi di perangkat lain keluar dan user mendapat email pemberitahuan", dan satu baris tabel batas: `Ganti password | 5 permintaan per user per menit`.

- [ ] **Step 5: Verifikasi**

```bash
vendor/bin/pint --test app/Http/Controllers/AkunPasswordController.php app/Notifications/PasswordDigantiNotification.php
npm run build
php -d memory_limit=1G vendor/bin/phpunit
```

Expected: Pint lulus untuk dua file itu, suite penuh lulus: 1414 test dasar ditambah test baru dari Task 1 sampai 3.

- [ ] **Step 6: Commit**

```bash
git add resources/views/components/app-layout.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/GantiPasswordTest.php
git commit -m "feat(akun): item menu ganti password dan dokumentasi"
```
