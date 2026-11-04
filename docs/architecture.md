# Arsitektur simedia

Dokumen ini menjelaskan struktur repo, stack, modul, data, API, dan frontend simedia.

## 1. Gambaran

simedia adalah satu aplikasi Laravel dengan antarmuka React lewat Inertia.js. Tidak ada server kedua.

| Bagian | Letak | Peran |
| --- | --- | --- |
| Backend | root repo | Laravel: API, rute halaman, model, layanan, pekerjaan latar, test |
| Frontend | `resources/js/` | React lewat Inertia: seluruh antarmuka pengguna |
| Templat | `resources/views/` | Satu berkas Blade akar yang memuat Inertia |

Halaman menerima data lewat props dari pengendali Laravel. Pada tahap prototipe, pengendali mengembalikan data contoh. Pada tahap integrasi, isi pengendali diganti dengan query dan layanan nyata tanpa mengubah komponen tampilan.

API `/api/v1` tetap ada untuk pemanggilan dari JavaScript dan pengujian kontrak, tetapi halaman Inertia tidak bergantung padanya.

## 2. Stack

| Area | Nilai |
| --- | --- |
| Bahasa backend | PHP 8.4 |
| Kerangka backend | Laravel 13 |
| Autentikasi | Sesi Laravel, satu asal, tanpa CORS lintas asal |
| Jembatan frontend | Inertia.js versi Laravel dan React |
| Kerangka frontend | React 19 |
| Bahasa frontend | TypeScript 5.9 |
| Build | Vite 8 dengan plugin Laravel dan Tailwind |
| Gaya | Tailwind 4, mode CSS-first |
| Komponen | shadcn 4 gaya base-vega, warna dasar neutral |
| Primitif aksesibel | Base UI |
| Ikon | Phosphor, lewat `@phosphor-icons/react` |
| Grafik | recharts lewat pembungkus shadcn |
| Test backend | Pest 5, SQLite di memori, cache array |
| Format kode | Laravel Pint |

## 3. Struktur backend

```text
app/
  Console/Commands/       perintah artisan
  Contracts/              antarmuka untuk layanan luar
  Enums/                  kosakata status dan format
  Exceptions/             renderer galat API
  Http/
    Controllers/Api/V1/   pengendali endpoint API
    Controllers/          pengendali halaman Inertia
    Middleware/           penanganan permintaan
    Requests/Api/V1/      validasi permintaan
    Resources/Api/V1/     bentuk balasan
  Jobs/                   pekerjaan latar
  Models/                 model Eloquent
  Policies/               kepemilikan data
  Providers/              konfigurasi limiter
  Services/               logika domain
    Content/              kesiapan draft
    ImageGeneration/      panggilan Cloudflare, prompt, dan pabrik penyedia
```

Aturan lapisan: pengendali hanya memvalidasi lalu memanggil layanan. Logika domain berada di `Services`. Penyedia gambar adalah antarmuka di `Contracts/ImageGeneration`, sehingga layanan tidak memanggil SDK penyedia secara langsung.

Struktur yang masih berupa rencana dan belum ada: `Jobs/`, `Services/Ai`, `Services/Cache`, `Services/Composio`, `Services/Media`, dan `Services/Publishing`. Daftar itu dicatat di sini agar tidak dibaca sebagai kode yang sudah jalan.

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
| post_metrics | Metrik harian per pos terbit | Milik pengguna, konten, dan akun |

Id seluruh tabel berupa bigint, bukan ULID seperti di narvia-v1: frontend simedia memakai `id: number` di TypeScript, dan backend yang menyesuaikan. Kunci opsional yang kosong tidak dikirim resource, sehingga bentuk balasan cocok dengan tipe opsional di sisi klien.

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

Endpoint JSON berada di bawah `/api/v1` dan hanya dipakai untuk mutasi. Halaman membaca data lewat props Inertia dari pengendali, jadi tidak ada endpoint baca yang perlu dipanggil halaman.

| Endpoint | Tugas |
| --- | --- |
| POST /instagram-accounts/{id}/connection | Membalik status sambung lokal; belum menghubungi Instagram |
| POST /contents | Membuat draf baru |
| GET /contents/{id} | Membaca satu konten milik pengguna |
| DELETE /contents/{id} | Menghapus satu konten |
| DELETE /contents/bulk | Menghapus beberapa konten sekaligus |
| POST /contents/publish | Membuat jadwal `PENDING`; konten tetap Draft sampai benar-benar terkirim |

Rute bulk dan publish didaftarkan sebelum `/contents/{id}` supaya tidak terbaca sebagai id. Semua rute memakai middleware `web` dan `auth` sehingga CSRF dan sesi berlaku sama seperti halaman.

Endpoint lain pada daftar rencana (versi, pratinjau, generasi teks dan gambar, media, publikasi, Analytics) belum ada. Endpoint itu dicatat di sini saat modulnya dibangun.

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
| Cloudflare Workers AI | Satu-satunya penyedia gambar | Model flux-1-schnell |
| Penerbit berita | Impor gambar berita | Unduhan ke penyimpanan simedia |

Jerouter sudah dibuang: gambar hanya dibuat lewat Cloudflare Workers AI, tanpa rantai cadangan. Composio dan River masih rencana, belum dipanggil kode mana pun.

## 9. Frontend

```text
resources/
  js/
    app.tsx       titik masuk Inertia dan React
    pages/        komponen halaman per rute
    layouts/      shell, sidebar, header, navigasi bawah
    components/
      simedia/    komposisi antarmuka simedia
      ui/         primitif shadcn
    configs/      navigasi, tema, daftar platform
    lib/          logika murni
    types/        tipe data mengikuti props halaman
    actions/      fungsi pemanggil API untuk mutasi
  css/
    app.css       token Tailwind dan tema
  views/
    app.blade.php berkas Blade akar yang memuat Inertia
```

| Rute | Modul |
| --- | --- |
| /simedia/home | Dashboard |
| /simedia/content | Content |
| /simedia/content/create | Create |
| /simedia/accounts | Accounts |
| /simedia/accounts/{id} | Detail akun |
| /simedia/accounts/{id}/setup/location | Onboarding lokasi |
| /simedia/accounts/{id}/setup/template | Onboarding template |
| /simedia/accounts/callback | Penyelesaian penghubungan akun |
| /simedia/analytics | Analytics |

Awalan rute memakai `/simedia`, sama dengan nama sistem, sehingga kode dan alamat tidak memakai nama lama.

Tabel di atas memuat seluruh rute frontend yang direncanakan. Lima rute halaman frontend yang sudah terpasang di `routes/web.php`: `home`, `content`, `content/create`, `accounts`, dan `analytics`. Empat rute akun masih rencana: detail akun, onboarding lokasi, onboarding template, dan callback. `php artisan route:list --except-vendor` melaporkan sembilan rute terpasang: lima rute halaman itu, rute `/` yang mengalihkan ke `/simedia/home`, `login` GET, `login` POST, dan `logout` POST. Tidak ada rute `/simedia/publication` maupun `/simedia/content/{id}`.

### Alur Content di frontend

Rute `/simedia/content` menyusun `pages/content.tsx` dari `mock/content.ts`, yang berisi dua belas baris terbit dan delapan draf. `buildPublicationGrid` di `lib/content-grid.ts` memisahkan draf dari publikasi dan memilih satu percobaan per konten; `STATE_LABEL` memberi label status. Halaman memegang tab, jumlah baris yang terlihat (`PAGE_SIZE = 8`), dan id yang sedang dibuka di dialog. Tab `All` merender `DraftStrip` di atas `ContentGrid`; tab `Published` dan `Drafts` merender `ContentGrid` yang sama. `ContentDetailDialog` menampilkan detail dari baris yang dipilih.

Tidak ada rute detail. Detail konten adalah dialog di halaman yang sama, sehingga tidak ada `whereNumber('id')`, dan halaman ini tidak memanggil endpoint backend apa pun. Endpoint `GET/PATCH/DELETE /contents/{id}` di §6 masih rencana.

### Alur Create di frontend

Rute `/simedia/content/create` merangkai lima tahap di `pages/create.tsx`. Tahap disimpan sebagai `Stage` di state halaman; tidak ada rute terpisah per tahap.

| Tahap | Komponen | Lebar | Kapan muncul |
| --- | --- | --- | --- |
| `account` | `create/CreateAccountDialog` | 420px | Selalu, pertama |
| `mode` | `create/CreateModeDialog` | 420px | Setelah akun dipilih |
| `source` | `create/CreateSourceDialog` | 510px | Hanya bila mode `ai`; sekaligus mengisi jumlah slide |
| `pick` | `create/CreatePickDialog` | 770px | Setelah sumber dipilih |
| `ai-process` | `create/CreateAiProcessDialog` | 770px | Bila referensi dipilih, bukan Start from scratch |
| `wizard` | `wizard/CreateWizard` | 510px dan 770px | Terakhir |

| Aturan | Ketentuan |
| --- | --- |
| Data berita | `NewsItem[]` dikirim halaman dari `GET /api/v1/news` lewat props; `DemoNewsSeeder` mengisi 12 baris contoh |
| Katalog klien | `configs/templates.ts` dan `configs/instagram-posts.ts`; keduanya definisi klien, bukan data server |
| Penyambungan referensi | `draftSeedForReference` di `lib/wizard.ts` mengubah pilihan menjadi `Partial<WizardDraft>` |
| Masuk ke wizard | `CreateWizard` menerima `initialDraft`; tanpa `startAt` draf berisi membuka tahap Detail |
| Tahap awal wizard | `startAt` memaksa tahap pembuka; hasil generate memakai `startAt={0}` agar mendarat di Media |
| Tahapan generate | `AI_PROCESS_STAGES` dan `aiProcessProgress` di `lib/ai-process.ts`; indeks tahap dibaca dari status server, bukan timer |
| Alur AI | `useAiGeneration` di `lib/use-ai-generation.ts`: simpan draf → `POST /contents/{id}/generations` → pilih versi → `POST /contents/{id}/image-generations/batches` |
| Draf hasil generate | Teks dari `output` generasi, media dari batch gambar; slide tanpa hasil pakai gambar referensi |
| Simpan draf | `POST /api/v1/contents` untuk draf manual, `PATCH /api/v1/contents/{id}` untuk draf yang dibuat alur AI |
| Unggah media | Foto lokal diunggah dulu ke `POST /api/v1/media`; payload simpan hanya menerima URL `https://` |
| Batas slide | `MAX_SLIDES = 5` dan `clampSlideCount` di `lib/ai-process.ts`; nilai dikoreksi saat diketik |
| Kembali dari Media | `CreateWizard` menerima `onBack`; panah kiri di tahap Media kembali ke `pick` bila ada referensi, selain itu ke `mode` |
| Gerbang tiap tahap | `stepComplete` di `lib/wizard.ts` menggerbangi ketiga tahap, termasuk Media yang mensyaratkan 1 gambar atau 3–5 untuk carousel |
| Notice validasi | `missingForStep` di `WizardValidationNotice.tsx` harus mencerminkan `stepComplete`; kolom yang wajib di kedua format disebut sebelum cabang format |

Teks AI, gambar AI, dan publikasi memanggil penyedia sungguhan. Job teks (`GenerateContentTextJob`) menulis versi AI sebagai kandidat dan tidak pernah memilihnya; pemilihan adalah `PATCH /contents/{id}/selected-version`. Job gambar (`GenerateImageBatchJob`) menulis URL ke versi yang sedang dipilih. Tanpa kunci penyedia, keduanya gagal dengan pesan yang menyebut apa yang belum disiapkan, bukan mengaku berhasil.

### Pola data frontend

| Tahap | Alur |
| --- | --- |
| Prototipe | Pengendali Laravel mengirim data contoh sebagai props, halaman merender |
| Integrasi | Pengendali Laravel mengirim data nyata sebagai props, halaman tidak berubah |
| Mutasi | Halaman memanggil aksi Inertia atau `fetch` ke `/api/v1`, lalu Inertia memuat ulang props |

Halaman tidak pernah mengambil data sendiri saat dirender. Data datang dari pengendali supaya satu sumber kebenaran tetap di backend.

### Konsekuensi dari Next.js

| Hal | Next.js | Inertia |
| --- | --- | --- |
| Jumlah server | Dua | Satu |
| CORS dan CSRF lintas asal | Wajib | Tidak ada |
| Aksi server | `'use server'` | Pengendali Laravel dan aksi Inertia |
| Navigasi | `next/link` | `Link` Inertia |
| Status URL | `nuqs` atau `useSearchParams` | Props dikirim pengendali, atau `useQuery` pengganti kecil |
| Font | `next/font` | Font dibundel Vite |
| Lapisan perantara | 1.400 baris klien API dan aksi server di v1-fe | Dihapus; halaman menerima props |
| Nama cookie sesi | Dikonfigurasi di dua sisi | Satu sisi, mengikuti nama aplikasi |

## 10. Runtime pengembangan

| Layanan | Alamat |
| --- | --- |
| PostgreSQL | 127.0.0.1:5432 lewat compose simedia (`simedia-postgres`) |
| Cache | 127.0.0.1:6379 lewat compose simedia (`simedia-redis`) |
| Aplikasi | 127.0.0.1:8010 |
| Aset | Vite dev server, dimuat lewat aplikasi |
| Media publik | Terowongan bernama, HTTPS |

Satu pekerja antrean saja yang boleh berjalan untuk publikasi, agar tidak ada terbit ganda.

## 11. Konfigurasi

| Kelompok | Kunci penting |
| --- | --- |
| Aplikasi | APP_NAME, APP_URL, APP_LOCALE |
| Basis data | DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD |
| Sesi | SESSION_DRIVER, SESSION_LIFETIME, SESSION_SECURE_COOKIE |
| Cache | CACHE_STORE, READ_CACHE_ENABLED, READ_CACHE_TTL |
| Redis | REDIS_CLIENT, REDIS_HOST, REDIS_PORT, REDIS_PASSWORD |
| Media | MEDIA_DISK, MEDIA_PUBLIC_URL, NEWS_IMAGE_HOSTS |
| Composio | COMPOSIO_API_KEY, COMPOSIO_BASE_URL, COMPOSIO_AUTH_CONFIG_ID |
| Teks AI | RIVER_API_KEY, RIVER_MODEL |
| Gambar | CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_AI_API_TOKEN, CLOUDFLARE_IMAGE_MODEL, CLOUDFLARE_IMAGE_STEPS, CLOUDFLARE_IMAGE_TIMEOUT |

Rahasia hanya boleh berada di `.env`. Rahasia tidak boleh masuk dokumen, log, atau commit.

## 12. Batas

- Dokumen ini tidak memuat keputusan produk; keputusan produk berada di `PRD.md`.
- Perubahan kontrak API harus dicatat di dokumen ini sebelum dipakai frontend.
- Nama tabel lama sengaja dipertahankan pada tahap ini. Rute halaman tidak demikian: `/simedia/publication` dan `/simedia/content/{id}` sudah dihapus.
