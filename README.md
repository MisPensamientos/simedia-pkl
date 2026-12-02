# simedia

Pintu masuk dokumentasi dan panduan deployment **simedia** — aplikasi tunggal yang menggabungkan backend Laravel 12/13 dan antarmuka React (Inertia v3) untuk produksi, penjadwalan, dan publikasi konten Instagram.

Status pekerjaan terperinci ada di [`docs/todo.md`](docs/todo.md), dan riwayat perubahan ada di [`CHANGELOG.md`](CHANGELOG.md).

### Sorotan Modul Templates
- **Full-Workspace Manual Editor** (`/simedia/templates` → **Create template**): editor visual 3 kolom (*Elements & Layers*, *Canvas 1080px*, *Properties Inspector*) dengan sistem layer dinamis (`slot`, `logo`, `text`, `shape` termasuk `stripes` & `wave`, dan `scrim`), drag & snap guide, resize, z-order, Undo/Redo, serta mode `Shared` / `Per-slide`.
- **Upload Logo per Template & Mode Hibrida:** unggah logo PNG/WebP/JPEG (`POST /api/v1/templates/assets`) dengan preset mask (`Original`, `Rounded`, `Circle`) yang dapat dipasang di template manual baru maupun di atas template default/AI lama.
- **Create from reference (AI Vision Multi-Layer):** memecah setiap objek visual referensi menjadi layer individual yang dapat diedit penuh, mendeteksi posisi logo secara otomatis (wajib unggah logo sebelum simpan), dan menyediakan handoff 1-klik ke **Full workspace**.

---

## Setup & Deployment

### 1. Prasyarat Server
| Komponen | Kebutuhan |
| --- | --- |
| PHP | PHP 8.4 dengan ekstensi `pdo_pgsql`, `curl`, `mbstring`, `fileinfo`, `gd`/`imagick` |
| Database | PostgreSQL 18 (juga dipakai untuk `CACHE_STORE=database`, `SESSION_DRIVER=database`, dan `QUEUE_CONNECTION=database`) |
| Node.js | Node 20+ & npm (hanya untuk tahap build aset Vite) |
| Biner opsional | `yt-dlp` (untuk scrape video pada modul Sentiment) dan `ffmpeg` (bila encoding video diaktifkan) |
| Web server / PHP | Batas upload minimal `300M` (`upload_max_filesize=300M`, `post_max_size=310M`, `client_max_body_size 310m` di Nginx) untuk unggah video Reels |
| Domain & TLS | Wajib **HTTPS** publik agar media di `/storage/...` dapat diunduh langsung oleh Instagram Graph API (lewat Composio) |

### 2. Variabel Lingkungan (`.env`)
Salin `.env.example` menjadi `.env` di server (jangan pernah meng-commit `.env`), lalu isi kunci berikut:

- **Aplikasi & Keamanan:**
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_URL=https://domain-anda.com`
  - `APP_KEY=` *(salin dari server lama bila memulihkan dump agar sesi & data terenkripsi tetap valid, atau generate baru untuk instalasi bersih)*
  - `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`
- **Database & Cache:**
  - `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
  - `CACHE_STORE=database`
  - `QUEUE_CONNECTION=database`
- **Integrasi Eksternal:**
  - **Composio:** `COMPOSIO_API_KEY`, `COMPOSIO_BASE_URL`, `COMPOSIO_AUTH_CONFIG_ID`, `COMPOSIO_TOOL_VERSION`, `COMPOSIO_TIMEOUT` *(callback URL dikirim otomatis dari `APP_URL`/rute `/simedia/accounts`)*
  - **AI Gateway (9router — teks, AI Vision template, & gambar):** `AI_PROVIDER=9router`, `NINEROUTER_API_KEY`, `NINEROUTER_BASE_URL`, `NINEROUTER_MODEL`, `NINEROUTER_VISION_MODEL`, `NINEROUTER_IMAGE_MODEL`
  - **Gambar AI (Cloudflare):** `IMAGE_GENERATION_ENABLED=true`, `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_AI_API_TOKEN`, `CLOUDFLARE_IMAGE_MODEL=@cf/black-forest-labs/flux-1-schnell`
  - **Referensi Post & Pencarian:** `APIFY_TOKEN`, `APIFY_BASE_URL`, `APIFY_INSTAGRAM_ACTOR`, `SERPER_API_KEY`

### 3. Instalasi & Build Produksi
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan storage:link
php artisan migrate --force
php artisan optimize
```

> **Catatan migrasi dari server lama:** Jika memindahkan database PostgreSQL yang sudah berisi akun Instagram aktif, jalankan restore `pg_dump` **sebelum** `php artisan migrate --force`, dan jangan jalankan `migrate:fresh` atau `key:generate`. Panduan lengkap ada di [`docs/deployment-persistence.md`](docs/deployment-persistence.md).

### 4. Membuat Akun Operator
Di production, `DatabaseSeeder` otomatis menolak membuat akun demo (`demo@simedia.test`). Kelola akun operator lewat perintah Artisan:

```bash
# Lihat daftar seluruh akun operator (id, nama, username, email)
php artisan users:list

# Buat akun operator baru (otomatis mengisi composio_user_id & template default)
php artisan users:create

# Ubah nama, username, email, atau password akun tanpa mengubah composio_user_id
php artisan users:update

# Hapus akun operator secara permanen
php artisan users:delete
```

### 5. Proses Latar Belakang (Wajib Berjalan)
- **Queue Worker (Supervisor / systemd):**
  ```bash
  php artisan queue:work --tries=3 --timeout=300
  ```
  Jalankan **tepat 1 worker** untuk publikasi Instagram agar tidak terjadi terbit ganda (*double publish*).
- **Scheduler (Cron tiap menit):**
  ```cron
  * * * * * cd /path/to/simedia && php artisan schedule:run >> /dev/null 2>&1
  ```
  Menjalankan publikasi terjadwal (`publications:process-scheduled`) dan verifikasi koneksi akun harian pukul 03:00 (`accounts:verify`).

### 6. Verifikasi Pasca-Deploy
```bash
php artisan migrate:status
php artisan accounts:verify --sleep=0
```
Pastikan seluruh akun tampil `connected` di `/simedia/accounts`, file di `/storage/...` dapat diakses via HTTPS publik, dan `LOG_CHANNEL=daily` aktif untuk rotasi log.

### 7. Dump & Restore Database (PostgreSQL)

#### Dump dari server produksi
Jalankan langsung di server:
```bash
sudo -u postgres pg_dump -Fc simedia > simedia-backup.dump
```
Atau tarik langsung ke komputer lokal lewat SSH:
```bash
ssh simedia.boxd "sudo -u postgres pg_dump -Fc simedia" > simedia-backup.dump
```

#### Restore ke server tujuan
Jalankan restore **sebelum** `php artisan migrate --force` (dan jangan jalankan `migrate:fresh`):
```bash
sudo -u postgres pg_restore --clean --if-exists -d simedia simedia-backup.dump
cd /var/www/simedia && sudo -u www-data php artisan migrate --force && sudo -u www-data php artisan optimize
```

#### Aturan API Key saat Restore Dump
- **Mempertahankan koneksi Instagram eksisting (tanpa OAuth ulang):** gunakan **`COMPOSIO_API_KEY`** dari proyek/akun Composio yang sama (rotate API key di proyek Composio yang sama juga aman). Disarankan memakai `APP_KEY` yang sama agar sesi login tetap valid.
- **Pindah ke akun/proyek Composio yang berbeda:** ganti `COMPOSIO_API_KEY` dan kosongkan `COMPOSIO_AUTH_CONFIG_ID=` di `.env`, muat ulang cache, lalu reset referensi sesi Composio lama agar daftar akun, template, dan riwayat konten tetap terjaga:
  ```bash
  sudo -u postgres psql -d simedia -c "UPDATE instagram_accounts SET status = 'disconnected', connected_account_id = NULL, connected_at = NULL WHERE status = 'connected';"
  ```
  Setelah itu hubungkan ulang (*Reconnect*) akun Instagram melalui `/simedia/accounts`.
- **API key lain (`GOOGLE_AI_API_KEY`, `CLOUDFLARE_AI_API_TOKEN`, `APIFY_TOKEN`):** bersifat *stateless* dan bebas diganti kapan saja tanpa memengaruhi data dump.

### 8. Rincian Estimasi Biaya API Key (Production)
Estimasi berikut khusus biaya **API key pihak ketiga** di luar server dan domain (kurs referensi ~Rp16.700/USD; harga dapat berubah mengikuti kebijakan masing-masing penyedia):

| API Key | Fungsi di `simedia` | Free Tier | Paid Tier | Estimasi (~1.000 draft/bln) |
| --- | --- | --- | --- | --- |
| **Google AI Studio** (`GOOGLE_AI_API_KEY`) | Generasi teks, caption, carousel, dan batch (`gemini-3.5-flash` / `-lite`) | $0 *(RPM/RPD ketat, mudah kena `HTTP 429` saat batch)* | **Pay-as-you-go** (tanpa biaya bulanan): Flash ~$0.75/1M in & ~$3.75/1M out; Flash-Lite ~$0.10–0.30/1M in & ~$0.40–2.50/1M out | **~$2 – $5 / bulan** (~Rp35rb – Rp85rb) |
| **Cloudflare Workers AI** (`CLOUDFLARE_AI_API_TOKEN`) | Generasi gambar slide AI (`flux-1-schnell`, 4 steps) | **$0** — 10.000 Neurons/hari (±57 gambar/hari atau ~1.700 gambar/bln) | **Pay-as-you-go:** $0.011 / 1.000 neurons (±$0.0019/gambar) | **$0** *(Free Tier)*, atau ~$2 per 1.000 gambar ekstra |
| **Composio** (`COMPOSIO_API_KEY`) | Koneksi OAuth & publikasi Instagram | **$0** — 100.000 tool calls/bulan | **Pro Plan:** $29/bulan (rate limit lebih tinggi, overage $0.0003/call) | **$0** *(Free Tier sangat mencukupi)* |
| **Apify** (`APIFY_TOKEN`) | Scrape referensi post Instagram | **$0** — $5 kredit/bulan (±1.800 post @ $2.70/1.000 hasil) | **Starter Plan:** $29/bulan (kredit $29 ≈ ±10.700 post/bln) | **$0** *(<1.800 post/bln)* atau **$29/bln** jika intensif |

**Ringkasan skenario bulanan:**
- **Produksi Efisien (rekomendasi awal):** `~$2 – $6 / bulan` (~Rp35rb – Rp100rb) — hanya mengaktifkan billing *pay-as-you-go* Google AI Studio agar batch lancar tanpa `429`; tiga provider lain cukup di Free Tier.
- **Produksi Menengah (scrape referensi tinggi):** `~$35 – $40 / bulan` (~Rp585rb – Rp670rb) — Google AI Paid + Apify Starter ($29) + overage Cloudflare ringan.
- **Produksi Skala Besar (full paid):** `~$65 – $75 / bulan` (~Rp1,1jt – Rp1,25jt) — Google AI Paid + Composio Pro ($29) + Apify Starter ($29) + Cloudflare Paid.

---

## Dokumentasi

### Urutan baca

| Urutan | Dokumen | Dibaca untuk |
| --- | --- | --- |
| 1 | [`docs/PRD.md`](docs/PRD.md) | Memahami produk, pengguna, cakupan, dan aturan bisnis |
| 2 | [`docs/architecture.md`](docs/architecture.md) | Memahami struktur repo, stack, data, API, dan frontend |
| 3 | [`docs/design.md`](docs/design.md) | Memahami tampilan, token, komponen, ikon, dan pola halaman |
| 4 | [`docs/workflow.md`](docs/workflow.md) | Memahami peran, tahap kerja, audit, dan aturan commit |
| 5 | [`docs/skill.md`](docs/skill.md) | Memahami batas kerja agen dan standar kode |
| 6 | [`docs/todo.md`](docs/todo.md) | Melihat status pekerjaan |
| 7 | [`docs/deployment-persistence.md`](docs/deployment-persistence.md) | Runbook pindah server tanpa putus akun Instagram & sesi login |

### Daftar dokumen

| Dokumen | Isi | Kapan diperbarui |
| --- | --- | --- |
| `docs/PRD.md` | Produk, pengguna, alur, cakupan, aturan bisnis | Hanya dengan persetujuan Product Owner |
| `docs/architecture.md` | Struktur repo, stack, runtime, modul backend, model data, API, frontend | Setelah modul disetujui |
| `docs/design.md` | Token warna, tipografi, komponen, ikon, pola halaman, aksesibilitas | Setelah modul antarmuka disetujui |
| `docs/workflow.md` | Peran, tahap kerja, audit, dokumentasi, commit, lingkungan | Saat proses berubah |
| `docs/skill.md` | Peran agen, alat, standar frontend dan backend, larangan | Hanya dengan persetujuan Product Owner |
| `docs/todo.md` | Status pekerjaan per modul dan per tahap | Setelah modul selesai dan setelah audit |
| `docs/deployment-persistence.md` | Runbook dump/restore PostgreSQL untuk menjaga sesi & koneksi Composio | Saat alur deployment berubah |
| `CHANGELOG.md` | Riwayat perubahan fitur, perbaikan, dan rilis | Setiap fitur selesai dan disetujui |
| `AGENTS.md` | Pintu masuk agen di root repo | Hanya dengan persetujuan Product Owner |

### Struktur repo

```text
simedia/
  app/                  kode backend Laravel
  bootstrap/
  config/
  database/
  routes/               rute API dan rute halaman
  tests/
  resources/
    js/                 React lewat Inertia
      pages/            komponen halaman per rute
      layouts/          shell, sidebar, header, navigasi bawah
      components/       komposisi simedia dan primitif shadcn
      configs/          navigasi, tema, daftar platform, katalog template
      lib/              logika murni dan kamus i18n (`lib/i18n/`)
      types/            tipe data
    css/                token Tailwind dan tema
    views/              berkas Blade akar Inertia
  docs/                 dokumentasi proyek
  compose.yaml          layanan pengembangan PostgreSQL dan Redis
  AGENTS.md
  CLAUDE.md
  README.md
```

Tidak ada folder `actions/`: pemanggil API untuk mutasi berada di `lib/` dan di halaman yang memakainya.

### Aturan dokumen

| Aturan | Penerapan |
| --- | --- |
| Bahasa | Indonesia sederhana, kalimat pendek, tanpa singkatan yang tidak dijelaskan |
| Bentuk | Tabel untuk daftar, checklist untuk status, paragraf pendek untuk penjelasan |
| Rujukan | Tanpa nomor bagian, tanpa kode keputusan, tanpa nama berkas sistem lama |
| Satu istilah | Satu istilah dipakai dengan satu arti di semua dokumen |
| Nama modul | Nama modul dan label antarmuka ditulis sesuai antarmuka (`EN` default, `ID` via toggle `ID / EN`) |
| Fitur rencana | Hanya boleh muncul di tabel rencana pada PRD dan tidak boleh dibaca sebagai fitur tersedia |
| Dokumen baru | Jangan membuat dokumentasi baru; perbarui dokumen yang ada. Pengecualian hanya dengan perintah Product Owner |
| Bukti | Fitur backend yang ditandai selesai harus punya bukti test; fitur frontend memakai bukti audit |
| Selisih | Bila dokumen berbeda dari kode, kode dan test menjadi bukti; selisih dicatat lalu diperbaiki |

### Sumber kebenaran

| Hal | Sumber |
| --- | --- |
| Perilaku produk dan cakupan | `docs/PRD.md` |
| Struktur teknis dan kontrak API | `docs/architecture.md` |
| Aturan tampilan | `docs/design.md` |
| Proses kerja dan audit | `docs/workflow.md` |
| Batas kerja agen | `docs/skill.md` |
| Status pekerjaan | `docs/todo.md` |

Dokumen tidak boleh mengklaim fitur yang belum ada. Fitur yang belum diputuskan tidak ditulis, kecuali masuk tabel rencana di PRD.
