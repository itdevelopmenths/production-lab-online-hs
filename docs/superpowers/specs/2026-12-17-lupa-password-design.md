# Lupa password lewat link email

Tanggal: 2026-12-17. Status: disetujui.

## Tujuan

User yang lupa password bisa membuat password baru sendiri lewat link yang dikirim ke emailnya, tanpa meminta admin.

Bukan bagian pekerjaan ini: MFA, verifikasi email saat akun dibuat, kode OTP, dan perubahan aturan password di menu User.

## Kondisi sekarang

- Auth hanya `LoginController` (login dan logout). Login belum dibatasi percobaannya.
- Tabel `password_reset_tokens` sudah ada dan konfigurasi broker `users` sudah ada di `config/auth.php`.
- `.env.example` dan `.env` lokal memakai `MAIL_MAILER=log`.
- Tidak ada queue worker di server.
- Rantai request di server: browser, `nginx-proxy` (TLS), `sc_online_nginx`, PHP-FPM. `trustProxies` belum diatur.
- Session memakai driver `database`.

## Pendekatan yang dipertimbangkan

1. **`Password` broker bawaan Laravel dengan controller dan view sendiri (dipilih).** Token ter-hash, sekali pakai, dan ada masa berlaku tanpa kode tambahan.
2. **Laravel Breeze atau Fortify.** Breeze menimpa halaman login yang sudah ada. Fortify menambah paket untuk broker yang sama.
3. **Tabel token atau kode OTP buatan sendiri.** Menulis ulang yang sudah disediakan framework, dengan risiko keamanan lebih besar.

## Desain

### Alur

1. Halaman login mendapat link "Lupa password?".
2. `GET /lupa-password` menampilkan form email. `POST` memvalidasi format email.
3. Setelah itu pesannya selalu sama: "Jika email terdaftar, link reset sudah dikirim." Ini berlaku untuk email terdaftar, tidak terdaftar, kena jeda, dan gagal kirim.
4. `Password::sendResetLink` dijalankan lewat `defer()` (setelah respons terkirim), supaya waktu respons tidak membedakan email terdaftar. Error pengiriman dicatat di log.
5. `GET /reset-password/{token}` menampilkan form password baru dan konfirmasi.
6. `POST` mengganti password, lalu mengarahkan ke login dengan pesan sukses.
7. Token tidak valid, token kedaluwarsa, dan email tidak dikenal memakai satu pesan: "Link tidak valid atau kedaluwarsa."

Route reset bernama `password.request`, `password.email`, `password.reset`, dan `password.update`, semuanya di grup `guest`.

### Aturan keamanan

- **Masa berlaku:** 30 menit (`auth.passwords.users.expire`). Jeda per akun tetap 60 detik.
- **Aturan password:** `Password::min(8)->uncompromised()` dan `confirmed`. Jika layanan pengecekan kebocoran tidak bisa diakses, pengecekan itu dilewati.
- **Link:** dibuat dari `config('app.url')` lewat `ResetPassword::createUrlUsing`, bukan dari header request.
- **Mailer belum dikonfigurasi:** jika environment `production` dan mailer default `log` atau `array`, link tidak dibuat dan tidak dikirim. Catat peringatan di log. Pesan ke user tetap sama.
- **Setelah password diganti:** `remember_token` diganti, semua baris `sessions` milik user dihapus, dan user menerima email "password Anda telah diganti" (juga dikirim setelah respons).
- **Log:** catat permintaan reset dan reset berhasil (id user dan IP). Token tidak pernah dicatat.
- **Header halaman reset:** `Referrer-Policy: no-referrer` dan `Cache-Control: no-store`.

### Pembatasan percobaan

- **Login:** 5 kali gagal per kombinasi email dan IP per menit, serta 20 percobaan per IP per menit. Hitungan per email dan IP direset saat login berhasil. Pesan penolakan menyebut sisa waktu tunggu.
- **Lupa password dan reset:** 5 permintaan per IP per menit untuk tiap route `POST`.
- **`trustProxies`:** percayai hanya rentang jaringan privat, hanya header `X-Forwarded-For` dan `X-Forwarded-Proto`. `X-Forwarded-Host` tidak dipercaya.

### Tampilan

Kedua halaman baru dan isi email berbahasa Indonesia, mengikuti gaya `resources/views/auth/login.blade.php` (termasuk mode gelap).

## Pengujian

Feature test:

- email terdaftar menerima notifikasi, email tidak terdaftar tidak, dan pesannya sama;
- link memakai `APP_URL` walau header `Host` lain;
- reset berhasil, token tidak bisa dipakai dua kali, token kedaluwarsa ditolak;
- password bocor atau terlalu pendek ditolak;
- sesi lama dan `remember_token` dibatalkan;
- production dengan mailer `log` tidak mengirim dan tidak membuat token;
- batas percobaan login dan lupa password bekerja.

## Syarat di server

- `.env` produksi diisi SMTP (`MAIL_MAILER=smtp`, host, port, user, password, pengirim) dan `APP_URL` berawalan `https://`.
- Domain email semua user harus milik perusahaan.
- Akun hasil seeder yang masih memakai password `password` harus diganti atau dinonaktifkan.
- Jika ada CDN atau proxy lain di depan `nginx-proxy`, rentang IP-nya perlu ditambahkan ke `trustProxies`.

## Risiko tersisa

Token ada di URL sehingga bisa tercatat di access log nginx. Masa berlaku 30 menit dan sekali pakai membatasi dampaknya.

## Diserahkan ke pelaksana

Nama class controller, request, dan notifikasi, serta susunan view bersama.
