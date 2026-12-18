# Deploy — SC Online (production-lab-online-hs)

Alur: **push ke `main`** → GitHub Actions build image Docker → push ke GHCR →
deploy otomatis ke VPS produksi via SSH.

App ini jalan di **VPS yang sama dengan POS-Harumnya**, tapi terisolasi
(DB, assets, domain sendiri). `nginx-proxy` + `acme-companion` milik stack
POS-Harumnya dipakai bersama — routing by domain, SSL otomatis lewat
Let's Encrypt.

```
push main ──► [deploy.yml] build image (:<sha> + :latest) ──► deploy ke VPS (sc.harumnya.cloud)
```

---

## Setup satu kali (VPS + GitHub)

### 1. DNS
Tambah A record domain app ini (ganti `sc.harumnya.cloud` sesuai domain final)
→ **IP VPS yang sama** dengan POS-Harumnya.
Cek: `dig +short sc.harumnya.cloud` harus mengembalikan IP VPS.

### 2. Pastikan stack POS-Harumnya sudah jalan
`nginx-proxy` + `acme-companion` dipakai bersama dari stack POS-Harumnya.
```bash
docker ps --filter name=nginx-proxy   # harus ada & running
```
Workflow deploy otomatis mendeteksi nama network dari container `nginx-proxy`.
(Kalau nama container proxy bukan `nginx-proxy`, sesuaikan di `.github/workflows/deploy.yml`.)

### 3. Clone repo di VPS
```bash
ssh <user>@<vps>
sudo mkdir -p /var/www/production-lab-online-hs
sudo chown $USER:$USER /var/www/production-lab-online-hs
git clone https://github.com/itdevelopmenths/production-lab-online-hs.git /var/www/production-lab-online-hs
```

### 4. Buat `.env` production
```bash
cd /var/www/production-lab-online-hs
cp .env.production.example .env
# edit .env: isi DB_PASSWORD, APP_URL, APP_DOMAIN sesuai domain final.
# APP_KEY biarkan kosong — workflow generate otomatis saat deploy pertama.
nano .env
```

### 5. GitHub Secrets
Repo GitHub ini terpisah dari repo POS-Harumnya, jadi secrets **perlu ditambah
baru** (meski VPS-nya sama) di Settings → Secrets and variables → Actions:
- `VPS_HOST` — IP / hostname VPS
- `VPS_USERNAME` — user SSH di VPS
- `VPS_SSH_KEY` — private key SSH (yang public key-nya sudah ada di `~/.ssh/authorized_keys` VPS)

`GITHUB_TOKEN` untuk push ke GHCR otomatis tersedia, tidak perlu ditambah.

### 6. (Opsional) Gate approval production
GitHub → Settings → Environments → **production** → **Required reviewers**.
Efek: setiap push ke `main` butuh approval manual sebelum deploy jalan.

### 7. Image GHCR privat → izinkan VPS pull
Image di GHCR default privat. Repo dan VPS memakai akun/organisasi yang sama
(`itdevelopmenths`), jadi `GITHUB_TOKEN` bawaan workflow cukup untuk
login+pull di VPS (dilakukan otomatis oleh langkah SSH di `deploy.yml`).

---

## Pemakaian sehari-hari

Cukup `git push origin main`. Workflow **Deploy to Production** jalan otomatis:
1. Build image (tag = commit SHA + `latest`), push ke GHCR.
2. SSH ke VPS, checkout commit yang sama, pull image, `docker compose up -d`.
3. Jalankan migration, `storage:link`, `optimize`.

Cek hasil deploy:
```bash
cd /var/www/production-lab-online-hs
docker compose ps
docker compose logs -f app
```

### HPP Produk Jadi (lapisan FIFO)

Setelah deploy, cocokkan saldo stok produk jadi dengan lapisan (hanya melaporkan):
```bash
docker compose exec app php artisan stok:rekonsiliasi-lapisan
```

Bila pernah rollback ke image lama lalu deploy ulang, lapisan **tidak**
disinkronkan otomatis. Tambal dulu, lalu jalankan rekonsiliasi lagi:
```bash
docker compose exec app php artisan tinker --execute="echo app(App\\Services\\Stok\\SaldoAwalLapisanService::class)->jalankan();"
docker compose exec app php artisan stok:rekonsiliasi-lapisan
```
Perintah tambal hanya mengisi selisih positif (stok lebih besar dari lapisan);
selisih negatif harus diperiksa manual.

### Email (lupa password)

Isi `.env` production, lalu jalankan `docker compose exec app php artisan optimize`:

- `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`.
  Selama mailer masih `log` atau `array`, link reset tidak dibuat: halaman tetap
  menjawab seperti biasa, dan peringatannya ada di log.
- `APP_URL` harus alamat `https://` yang benar, karena link reset dibuat darinya.

Sebelum dipakai:

- Domain email semua user harus milik perusahaan. Link reset dikirim ke alamat itu.
- Ganti atau nonaktifkan akun hasil seeder yang masih memakai password `password`.
- Jika ada CDN atau proxy lain di depan `nginx-proxy`, tambahkan rentang IP-nya ke
  `trustProxies` di `bootstrap/app.php`. Tanpa itu, batas percobaan per IP dipakai
  bersama oleh semua orang.

Setelah deploy, cek bahwa IP klien terbaca benar. Buka halaman login dari luar (termasuk dari
jaringan IPv6 bila ada), lalu lihat kolom `ip_address` di tabel `sessions` atau baris
`Permintaan reset password` di `storage/logs/laravel.log`. Harus muncul IP publik. Jika yang
muncul `172.x.0.1`, koneksi lewat `docker-proxy` dan `X-Forwarded-For` bisa dipalsukan klien
(batas percobaan bisa dilewati). Perbaiki dengan mempersempit `at:` di `trustProxies`
(`bootstrap/app.php`) hanya ke alamat container nginx-proxy.

Token reset ada di URL, sehingga bisa tercatat di access log nginx. Link berlaku
30 menit dan hanya sekali pakai.

---

## Catatan

- **Redis / queue worker tidak dipakai** — cache, session, dan queue app ini
  memakai driver `database` (lihat `.env.production.example`), jadi tidak ada
  container Redis di `docker-compose.yml`. Tambahkan sendiri kalau nanti
  dibutuhkan (mis. untuk queue job berat).
- Cert HTTPS di-issue otomatis oleh `acme-companion` milik POS-Harumnya begitu
  DNS resolve + container nginx app ini naik (lewat `nginx-proxy` di port 80/443).
- Backup DB harian otomatis (`db-backup` service, jam 03:00, retensi 7 hari)
  disimpan di `./backups` pada VPS.
- Kelola stack manual:
  ```bash
  cd /var/www/production-lab-online-hs
  docker compose ps
  docker compose logs -f app
  docker compose exec app php artisan tinker
  ```
