# Ganti password untuk user yang sedang login

Tanggal: 2026-12-18. Status: disetujui.

## Tujuan

User yang sedang login bisa mengganti passwordnya sendiri tanpa admin dan tanpa keluar dulu. Ini melengkapi fitur lupa password (`docs/superpowers/specs/2026-12-17-lupa-password-design.md`).

Bukan bagian pekerjaan ini: paksa ganti password saat login pertama, masa berlaku password, MFA, halaman profil (nama, email), dan perubahan di menu Users.

## Kondisi sekarang

- Tidak ada halaman profil atau ganti password. Satu-satunya cara user yang masih login: admin mengisi kolom password di menu Users.
- Menu user (nama, email, peran, "Keluar") ada di pojok bawah sidebar, di `resources/views/components/app-layout.blade.php`.
- Dari fitur lupa password sudah ada: helper `batasiPerIp()` dan limiter di `AppServiceProvider`, `PasswordDigantiNotification` beserta view emailnya, penghapusan baris `sessions` milik user, dan aturan `Password::min(8)->uncompromised()` dengan verifier berbatas waktu 5 detik.
- Sesi memakai driver `database`.

## Pendekatan yang dipertimbangkan

1. **Halaman sendiri di `/akun/password`, dibuka dari menu user (dipilih).** Error validasi tampil seperti halaman lain, dan password manager bekerja normal.
2. **Modal di dalam menu user.** Menampilkan error dan menjaga fokus lebih rumit, dan password manager kurang andal.
3. **Halaman "Profil" lengkap.** Terlalu luas: belum ada kebutuhan mengubah nama atau email.

## Desain

- **Akses:** route `akun.password.edit` (`GET /akun/password`) dan `akun.password.update` (`PUT /akun/password`) di grup `auth`. Semua peran yang login boleh, tanpa izin khusus dan tanpa entri di `PermissionCatalogService`.
- **Menu:** item "Ganti password" di menu user, di atas "Keluar".
- **Halaman:** memakai `<x-app-layout>` dengan tiga isian: password lama, password baru, ulangi password baru. Tampilan mengikuti halaman form lain.
- **Validasi:**
  - password lama harus benar (aturan `current_password`);
  - password baru: `Password::min(8)->uncompromised()`, `confirmed`, dan `different:current_password`;
  - semua pesan kesalahan berbahasa Indonesia (locale aplikasi `en`, jadi pesan kustom).
- **Batas percobaan:** limiter `ganti-password`, 5 permintaan per menit per user (kunci id user, bukan IP). Saat terlewati, kembali ke form dengan pesan "Terlalu banyak percobaan. Coba lagi dalam {N} detik."
- **Setelah berhasil:**
  - password diganti (cast `hashed` di model), `remember_token` diganti;
  - sesi lain milik user dihapus, sesi saat ini tetap login (sesi diregenerasi, lalu hapus baris `sessions` milik user selain id sesi baru);
  - catat `Log::info('Password diganti', user_id, ip)`, tanpa password;
  - kirim `PasswordDigantiNotification` lewat `defer`, dibungkus `try/catch` + `report()`. Notifikasi diberi parameter cara ("lewat link reset" atau "lewat halaman ganti password") yang dipakai di kalimat email. Bawaan tetap "lewat link reset" agar fitur lupa password tidak berubah;
  - kembali ke halaman dengan pesan "Password berhasil diganti."
- **Asumsi:** penghapusan sesi hanya berlaku untuk `SESSION_DRIVER=database`, sama seperti di fitur lupa password.

## Pengujian

Feature test:

- halaman hanya bisa dibuka setelah login dan bisa dibuka semua peran;
- password lama salah ditolak dan password tidak berubah;
- password baru sama dengan yang lama, terlalu pendek, konfirmasi beda, dan yang pernah bocor ditolak;
- berhasil: password baru berlaku, `remember_token` berubah, sesi lain terhapus tetapi sesi saat ini tetap login, email pemberitahuan terkirim dengan kalimat "halaman ganti password";
- percobaan keenam dalam semenit ditolak dengan pesan batas percobaan;
- layanan cek kebocoran mati tidak menghalangi ganti password;
- item menu tampil di layout.

## Risiko tersisa

Bila sesi pencuri sudah login, ia butuh password lama untuk mengganti password, jadi tidak bisa mengunci pemilik akun. Batasan itu hanya berlaku sejauh batas 5 percobaan per menit menahan tebakan password lama.

## Diserahkan ke pelaksana

Nama controller, form request, dan susunan view. Ikon item menu mengikuti gaya ikon yang sudah ada.
