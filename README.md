# simedia

Pintu masuk dokumentasi dan panduan deployment **simedia** — aplikasi tunggal yang menggabungkan backend Laravel 12/13 dan antarmuka React (Inertia v3) untuk produksi, penjadwalan, dan publikasi konten Instagram.

Status pekerjaan terperinci ada di [`docs/todo.md`](docs/todo.md).

---

## Setup & Deployment

### 1. Prasyarat Server
| Komponen | Kebutuhan |
| --- | --- |
| PHP | PHP 8.4 dengan ekstensi `pdo_pgsql`, `redis`, `curl`, `mbstring`, `fileinfo`, `gd`/`imagick` |
| Database | PostgreSQL 18 (atau versi PostgreSQL yang sama dengan dump) |
| Cache | Redis (untuk `CACHE_STORE=redis`, sesi koneksi sementara, dan rate limiter) |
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
  - `CACHE_STORE=redis`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`
  - `QUEUE_CONNECTION=database`
- **Integrasi Eksternal:**
  - **Composio:** `COMPOSIO_API_KEY`, `COMPOSIO_BASE_URL`, `COMPOSIO_AUTH_CONFIG_ID`, `COMPOSIO_TOOL_VERSION`, `COMPOSIO_TIMEOUT` *(pastikan OAuth callback di Composio diarahkan ke `https://domain-anda.com/simedia/accounts`)*
  - **Copy AI:** `GOOGLE_AI_API_KEY`, `GOOGLE_AI_BASE_URL`, `GOOGLE_AI_MODEL` (serta `RIVER_API_KEY`, `RIVER_BASE_URL`, `RIVER_MODEL` bila dipakai)
  - **Gambar AI:** `IMAGE_GENERATION_ENABLED=true`, `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_AI_API_TOKEN`, `CLOUDFLARE_IMAGE_MODEL=@cf/black-forest-labs/flux-1-schnell`
  - **Referensi Post:** `APIFY_TOKEN`, `APIFY_BASE_URL`, `APIFY_INSTAGRAM_ACTOR`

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
