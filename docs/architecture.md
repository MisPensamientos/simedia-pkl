# Arsitektur simedia

Dokumen ini menjelaskan struktur repo, stack, modul, data, API, dan frontend simedia.

## 1. Gambaran

simedia adalah satu aplikasi dengan dua bagian di satu repo:

| Bagian | Letak | Peran |
| --- | --- | --- |
| Backend | root repo | Laravel: API, model, layanan, pekerjaan latar, test |
| Frontend | `frontend/` | Next.js: seluruh antarmuka pengguna |

Frontend berbicara dengan backend hanya lewat API `/api/v1`. Pada tahap prototipe, frontend memakai data contoh lewat lapisan repository. Pada tahap integrasi, implementasi repository diganti dengan pemanggil API tanpa mengubah layar.

## 2. Stack

| Area | Nilai |
| --- | --- |
| Bahasa backend | PHP 8.4 |
| Kerangka backend | Laravel 13 |
| Autentikasi | Laravel Sanctum 4, sesi cookie pihak pertama |
| Test backend | Pest 5, SQLite di memori, cache array |
| Format kode | Laravel Pint |
| Basis data | PostgreSQL 18 |
| Cache | Redis |
| Antrean | Driver database |
| Sesi | Driver database |
| Kerangka frontend | Next.js 16, App Router, React 19 |
| Bahasa frontend | TypeScript 5.9 |
| Gaya | Tailwind 4, mode CSS-first |
| Komponen | shadcn 4 gaya base-vega, warna dasar neutral |
| Primitif aksesibel | Base UI |
| Ikon | Phosphor, lewat `@phosphor-icons/react/ssr` |
| Grafik | recharts lewat pembungkus shadcn |

## 3. Struktur backend

```text
app/
  Console/Commands/       perintah artisan
  Contracts/              antarmuka untuk layanan luar
  Enums/                  kosakata status dan format
  Exceptions/             renderer galat API
  Http/
    Controllers/Api/V1/   pengendali endpoint
    Middleware/           CORS
    Requests/Api/V1/      validasi permintaan
    Resources/Api/V1/     bentuk balasan
  Jobs/                   pekerjaan latar
  Models/                 model Eloquent
  Policies/               kepemilikan data
  Providers/              konfigurasi limiter
  Services/               logika domain
    Ai/                   teks dan perencana adegan gambar
    Cache/                cache baca
    Composio/             akun Instagram dan klien Composio
    Content/              kesiapan draft
    ImageGeneration/      batch, provider, prompt, penyimpanan
    Media/                thumbnail dan URL publik
    Publishing/           guard, penerbitan, rekonsiliasi
```

Aturan lapisan: pengendali hanya memvalidasi lalu memanggil layanan. Logika domain berada di `Services`. Pekerjaan latar berada di `Jobs`. Penerbit dan penyedia gambar adalah antarmuka di `Contracts`, sehingga layanan domain tidak pernah memanggil SDK penyedia secara langsung.

## 4. Model data

| Tabel | Isi | Relasi utama |
| --- | --- | --- |
| users | Pemilik data | Punya konten, akun, jadwal |
| contents | Konten | Milik pengguna; punya versi, target, jadwal, batch gambar |
| content_versions | Versi teks | Milik konten; sumber pengguna atau AI |
| content_targets | Media dan template per akun atau slide | Milik konten dan akun |
| content_generations | Permintaan teks AI | Milik konten dan pengguna |
| image_generation_batches | Batch gambar | Milik konten dan versi |
| image_generations | Satu hasil gambar | Milik batch |
| instagram_accounts | Akun Instagram | Milik pengguna |
| schedules | Jadwal publikasi | Milik pengguna, konten, akun |
| publication_attempts | Percobaan terbit | Milik jadwal |
| publication_state_logs | Riwayat status | Milik jadwal dan percobaan |

Catatan penamaan: nama tabel memakai pola lama dan sengaja tidak diganti. Pada tahap ini hanya merek yang berubah.

## 5. Kosakata status

| Kosakata | Nilai |
| --- | --- |
| Status konten | Draft, Published |
| Tipe konten | Reels, Single Image, Carousel, Story |
| Rasio | 4/5, 1/1 |
| Sumber versi | User, AI |
| Status publikasi | PENDING, SUBMITTING, PUBLISHED, FAILED, UNKNOWN, CANCELLED |
| Status teks AI | pending, processing, completed, failed |
| Status batch gambar | pending, processing, waiting, completed, partial, failed |
| Penyedia gambar | jerouter, cloudflare |
| Gaya gambar | photo, realistic, anime, cinematic, digital, 3d, cyberpunk, fantasy |

Tipe konten Reels dan Story tetap ada di kode warisan. Keduanya tidak ditawarkan di antarmuka dan tidak diterima oleh guard publikasi.

## 6. API

Semua endpoint berada di bawah `/api/v1`. Hanya `GET /ping` dan `POST /login` tidak memerlukan sesi.

| Area | Endpoint |
| --- | --- |
| Umum | GET /ping, POST /login |
| Dashboard | GET /dashboard/summary |
| Konten | GET dan POST /contents; GET, PATCH, DELETE /contents/{id} |
| Pratinjau | PATCH /contents/{id}/preview |
| Versi | GET /contents/{id}/versions; PATCH /contents/{id}/selected-version |
| Teks AI | POST /contents/{id}/generations; GET /contents/{id}/generations/{generation} |
| Gambar AI | POST /contents/{id}/image-generations/batches; GET /contents/{id}/image-generations/batches/{batch} |
| Jadwal dan terbit | POST /contents/{id}/schedule; POST /contents/{id}/publish |
| Media | POST /media; POST /media/import |
| Akun | GET dan POST /instagram-accounts; POST /instagram-accounts/complete |
| Akun per id | GET /instagram-accounts/{id}; POST verify; POST reconnect; DELETE |
| Publikasi | GET dan POST /publications; GET /publications/{id} |
| Publikasi aksi | POST /publications/{id}/cancel; POST /publications/{id}/reconcile |

Pada tahap Analytics, satu endpoint baru ditambahkan untuk metrik Instagram. Endpoint itu belum ada dan akan dicatat saat modulnya dibangun.

### Konvensi API

| Hal | Ketentuan |
| --- | --- |
| Bentuk galat | `{ error: { code, message, fields? } }` |
| Status galat | 400, 401, 403, 404, 409, 419, 422, 429, 500 |
| Paginasi | `page` dan `per_page`; nilai bawaan dan batas dicatat saat modul Content dibangun |
| Waktu | ISO-8601 UTC; tampilan WITA |
| Kepemilikan | Sumber daya milik pengguna lain dijawab 404 |
| Idempotensi | Header `Idempotency-Key` pada jadwal dan terbit |
| Bahasa pesan | Bahasa Inggris |

## 7. Jobs dan penjadwal

| Job | Tugas |
| --- | --- |
| GenerateContentTextJob | Membuat versi teks AI baru; tidak pernah memilih versi |
| GenerateImageBatchJob | Membuat satu batch dan satu gambar per slide; mencoba ulang dengan jeda; beralih penyedia saat galat sementara |
| PublishPublicationJob | Mengunci jadwal, memeriksa media publik, menerbitkan, mencatat hasil; tidak pernah diulang otomatis |

| Perintah | Tugas |
| --- | --- |
| publications:process-scheduled | Menjalankan terbit yang sudah waktunya |
| publications:backfill-urls | Memperbaiki URL publikasi lama |
| media:backfill-thumbnails | Membuat thumbnail yang belum ada |
| accounts:reconcile | Menyinkronkan status akun |
| contents:purge-seed-drafts | Membersihkan draft hasil seeder |

## 8. Integrasi luar

| Layanan | Dipakai untuk | Tool atau endpoint |
| --- | --- | --- |
| Composio | Akun Instagram dan penerbitan | INSTAGRAM_GET_USER_INFO, INSTAGRAM_POST_IG_USER_MEDIA, INSTAGRAM_CREATE_CAROUSEL_CONTAINER, INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH, INSTAGRAM_GET_IG_MEDIA |
| River | Teks AI dan perencana adegan | Endpoint gaya OpenAI |
| Jerouter | Gambar utama | POST images/generations |
| Cloudflare Workers AI | Gambar cadangan | Model flux-1-schnell |
| Penerbit berita | Impor gambar berita | Unduhan ke penyimpanan simedia |

Tool insight Instagram untuk Analytics belum dipakai kode mana pun. Ketersediaannya harus dibuktikan saat modul Analytics dibangun.

## 9. Frontend

```text
frontend/src/
  app/          rute dan aksi server
  components/
    layout/     header, sidebar, navigasi bawah, menu platform
    narvia/     komposisi antarmuka simedia
    ui/         primitif shadcn
  configs/      navigasi, tema, daftar platform
  lib/          logika murni
  server/       repository dan klien API
  types/        tipe data mengikuti kontrak API
  views/        tampilan per modul
```

| Rute | Modul |
| --- | --- |
| /narvia/home | Dashboard |
| /narvia/content | Content |
| /narvia/content/create | Create |
| /narvia/accounts | Accounts |
| /narvia/accounts/{id} | Detail akun |
| /narvia/accounts/{id}/setup/location | Onboarding lokasi |
| /narvia/accounts/{id}/setup/template | Onboarding template |
| /narvia/accounts/callback | Penyelesaian penghubungan akun |
| /narvia/publication | Publication |
| /narvia/analytics | Analytics |

Awalan rute tetap `/narvia` karena keputusan tahap ini hanya mengganti merek. Bila awalan ingin diganti menjadi `/simedia`, pekerjaan itu dicatat terpisah.

### Pola data frontend

| Tahap | Alur |
| --- | --- |
| Prototipe | Tampilan, aksi server, repository, data contoh |
| Integrasi | Tampilan, aksi server, repository, API |

Tampilan tidak pernah tahu dari mana data berasal. Penggantian implementasi repository tidak boleh mengubah layar, komponen, atau tipe.

### Klien API

| Hal | Ketentuan |
| --- | --- |
| Sesi | Ambil cookie CSRF, masuk, lalu teruskan cookie sesi |
| Nama cookie sesi | Mengikuti nama aplikasi, yaitu `simedia-session`; dibaca dari konfigurasi |
| Coba ulang | Sekali setelah 401 atau 419 |
| Waktu tunggu | 15 detik untuk baca, 60 detik untuk unggah |
| Lokasi | Hanya di server; tidak pernah dikirim ke peramban |

## 10. Runtime pengembangan

| Layanan | Alamat |
| --- | --- |
| PostgreSQL | 127.0.0.1:5432 lewat compose |
| Redis | 127.0.0.1:6379 lewat compose |
| Backend | 127.0.0.1:8000 |
| Frontend | localhost:3111 |
| Media publik | Terowongan bernama, HTTPS |

Sesi, CORS, dan domain stateful terikat pada port 3111. Satu pekerja antrean saja yang boleh berjalan untuk publikasi, agar tidak ada terbit ganda.

## 11. Konfigurasi

| Kelompok | Kunci penting |
| --- | --- |
| Aplikasi | APP_NAME, APP_URL, APP_LOCALE |
| Basis data | DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD |
| Sesi | SESSION_DRIVER, SESSION_LIFETIME, SESSION_SECURE_COOKIE |
| CORS | CORS_ALLOWED_ORIGINS |
| Sanctum | SANCTUM_STATEFUL_DOMAINS |
| Cache | CACHE_STORE, READ_CACHE_ENABLED, READ_CACHE_TTL |
| Media | MEDIA_DISK, MEDIA_PUBLIC_URL, NEWS_IMAGE_HOSTS |
| Composio | COMPOSIO_API_KEY, COMPOSIO_BASE_URL, COMPOSIO_AUTH_CONFIG_ID |
| Teks AI | RIVER_API_KEY, RIVER_MODEL |
| Gambar | IMAGE_PROVIDER, IMAGE_FALLBACK_PROVIDER, JEROUTER_API_KEY, CLOUDFLARE_ACCOUNT_ID |

Rahasia hanya boleh berada di `.env` backend dan `.env.local` frontend. Rahasia tidak boleh masuk dokumen, log, atau commit.

## 12. Batas

- Dokumen ini tidak memuat keputusan produk; keputusan produk berada di `PRD.md`.
- Perubahan kontrak API harus dicatat di dokumen ini sebelum dipakai frontend.
- Nama tabel dan rute lama sengaja dipertahankan pada tahap ini.
