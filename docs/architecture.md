# Arsitektur simedia

Dokumen ini menjelaskan struktur repo, stack, modul, data, API, dan frontend simedia.

## 1. Gambaran

simedia adalah satu aplikasi Laravel dengan antarmuka React lewat Inertia.js. Tidak ada server kedua.

| Bagian | Letak | Peran |
| --- | --- | --- |
| Backend | root repo | Laravel: API, rute halaman, model, layanan, pekerjaan latar, test |
| Frontend | `resources/js/` | React lewat Inertia: seluruh antarmuka pengguna |
| Templat | `resources/views/` | Satu berkas Blade akar yang memuat Inertia |

Halaman menerima data lewat props dari pengendali Laravel. Pengendali membaca data nyata dari basis data; data contoh hanya berasal dari seeder.

API `/api/v1` dipakai halaman untuk mutasi. Isi halaman datang dari props.

## 2. Stack

| Area | Nilai |
| --- | --- |
| Bahasa backend | PHP 8.4 |
| Kerangka backend | Laravel 13 |
| Autentikasi | Sesi Laravel, satu asal, tanpa CORS lintas asal |
| Jembatan frontend | Inertia.js versi Laravel dan React |
| Kerangka frontend | React 19 |
| Bahasa frontend | TypeScript 7 untuk `tsc`, TypeScript 6 untuk `typescript-eslint`, dipasang lewat alias npm |
| Build | Vite 8 dengan plugin Laravel dan Tailwind |
| Gaya | Tailwind 4, mode CSS-first |
| Komponen | shadcn 4 gaya base-vega, warna dasar neutral |
| Primitif aksesibel | Base UI |
| Ikon | Phosphor, lewat `@phosphor-icons/react` |
| Grafik | recharts lewat pembungkus shadcn |
| Test backend | Pest 5, SQLite di memori, cache array |
| Runtime pengembangan | PostgreSQL 18.6 lewat `compose.yaml` |
| Format kode | Laravel Pint |

## 3. Struktur backend

```text
app/
  Console/Commands/       perintah artisan
  Contracts/              antarmuka untuk layanan luar
  Enums/                  kosakata status dan format
  Exceptions/             galat penyedia gambar dan publishing
  Http/
    Controllers/Api/V1/   pengendali endpoint API
    Controllers/Auth/     masuk dan keluar
    Controllers/Simedia/  pengendali halaman Inertia
    Middleware/           penanganan permintaan
    Requests/Api/V1/      validasi permintaan
    Resources/Api/V1/     bentuk balasan
  Jobs/                   pekerjaan latar: teks, gambar, publikasi
  Models/                 model Eloquent
  Policies/               kepemilikan data
  Providers/              konfigurasi limiter
  Services/               logika domain
    Ai/                   teks AI lewat gateway OpenAI-compatible
    Composio/             akun Instagram, identitas (`users.composio_user_id`), dan siklus hidup koneksi
    Content/              kesiapan draft
    ImageGeneration/      panggilan Cloudflare, prompt, penyimpanan, batas laju
    Instagram/            klien Apify, normalizer, klasifikasi, re-host gambar, penyegar post
    News/                 pengambil feed, normalizer, dan penyegar berita
    Sentiment/            gerbang keyword, klasifikasi, penulisan draf, pencarian tersimpan
    Publishing/           guard, penerbitan, rekonsiliasi, dan proses terjadwal
  Support/                katalog provinsi
```

Aturan lapisan: pengendali hanya memvalidasi lalu memanggil layanan. Logika domain berada di `Services`. Penyedia gambar adalah `CloudflareImageGenerator` konkret; tidak ada antarmuka atau penyedia kedua.

Struktur yang masih berupa rencana dan belum ada: `Services/Cache` dan `Services/Media`. Daftar itu dicatat di sini agar tidak dibaca sebagai kode yang sudah jalan.

## 4. Model data

| Tabel | Isi | Relasi utama |
| --- | --- | --- |
| users | Pemilik data | Punya konten, akun, jadwal |
| contents | Konten | Milik pengguna; punya versi, target, jadwal, batch gambar |
| content_versions | Versi teks | Milik konten; sumber pengguna atau AI; menyimpan `photo_credit`, `show_source`, dan `credit_in_caption`; `slide_visual_briefs` menyimpan brief gambar bahasa Inggris per slide (null pada versi lama, dan builder jatuh ke copy slide) |
| instagram_posts | Cache post referensi per provinsi; `video_url` Reels disimpan sebagai salinan `/storage`, bukan URL CDN yang kedaluwarsa |
| content_targets | Foto sumber (`media_urls`), slide hasil render (`rendered_media_urls`), fingerprint input render (`rendered_fingerprint`, `rendered_video_urls`, `rendered_video_fingerprints`), dan template per akun. Setelah image batch, daftar slide yang lebih panjang ada di `content_versions.slide_media_urls` | Milik konten dan akun |
| content_generations | Permintaan teks AI | Milik konten dan pengguna |
| image_generation_batches | Batch gambar | Milik konten dan versi |
| image_generations | Satu hasil gambar | Milik batch |
| instagram_accounts | Akun Instagram | Milik pengguna |
| schedules | Jadwal publikasi | Milik pengguna, konten, akun; satu baris per pasangan konten+akun (indeks unik) |
| publication_attempts | Percobaan terbit | Milik jadwal |
| publication_state_logs | Riwayat status | Milik jadwal dan percobaan; `from_state` null pada transisi pertama |
| post_metrics | Metrik harian per pos terbit | Milik pengguna, konten, dan akun |
| instagram_posts | Post referensi hasil scrape per provinsi | Berdiri sendiri; diganti tiap refresh; satu baris per `location` + `short_code`; `usable` menyimpan verdict classifier, null untuk baris lama |
| news_items | Artikel hasil `news:refresh` dan pencarian keyword; edisi nasional dan lokal menyimpan hingga 20 artikel dengan gabungan Antara, Detik Regional, dan Tribunnews Daerah | Berdiri sendiri; satu baris per URL per edisi; `sentiment`, `sentiment_reason`, `sentiment_at` diisi lazy saat artikel tampil di Sentiment |
| templates | Template kustom dan default milik pengguna; `config.html`/`config.css` menyimpan overlay `custom-overlay`, `config.layers` dan `config.roles.{cover,content,cta}.layers` menyimpan layer visual dinamis (`slot`, `logo`, `text`, `shape`, `scrim`) untuk template manual dan mode hibrida, `config.designMode` memilih `shared` atau `per-role`, dan `config.roles.{cover,content,cta}` menyimpan desain per peran; `slug` unik per `user_id` | Milik pengguna; akun dan target konten merujuk `slug` |
| sentiment_posts | Sepuluh post berita teratas per keyword, putusan kelas, dan tautan Content per stance | Milik pengguna; unik per `user_id` + `keyword` + `short_code`; `rank` 1–10, `score`, `ranked_at`; `contra_content_id`/`pro_content_id` null saat draf dihapus |

Id seluruh tabel berupa bigint, bukan ULID seperti di narvia-v1: frontend simedia memakai `id: number` di TypeScript, dan backend yang menyesuaikan. Kunci opsional yang kosong tidak dikirim resource, sehingga bentuk balasan cocok dengan tipe opsional di sisi klien.

`InstagramPostResource` mengirim `image_urls` absolut untuk kontrak simpan dan `preview_urls` same-origin (`/storage/...`) untuk tampilan picker. Path preview tetap bekerja saat `MEDIA_PUBLIC_URL` menunjuk host yang mati.

Catatan penamaan: nama tabel memakai pola lama dan sengaja tidak diganti. Pada tahap ini hanya merek yang berubah.

## 5. Kosakata status

| Kosakata | Nilai |
| --- | --- |
| Status konten | Draft, Published |
| Tipe konten | Reels, Single Image, Carousel, Story |
| Rasio | 4/5, 1/1, 9/16 |
| Sumber versi | User, AI |
| Status publikasi | PENDING, SUBMITTING, PUBLISHED, FAILED, UNKNOWN, CANCELLED |
| Status teks AI | pending, processing, completed, failed |
| Status batch gambar | pending, processing, waiting, completed, partial, failed |
| Penyedia gambar | cloudflare |
| Gaya gambar | photo, realistic, anime, cinematic, digital, 3d, cyberpunk, fantasy |

Reels ditawarkan sebagai satu video dengan satu cover template 9:16. Story tetap ada di kode warisan, tidak ditawarkan di antarmuka, dan tidak diterima oleh guard publikasi.

## 6. API

Endpoint JSON berada di bawah `/api/v1`. Halaman memakainya untuk mutasi; tiga endpoint baca (`GET /news`, `GET /publications`, `GET /publications/{id}`) terpasang dan diuji, tetapi belum dipanggil halaman mana pun. Seluruh isi halaman datang lewat props Inertia dari pengendali.

| Endpoint | Tugas |
| --- | --- |
| POST /instagram-accounts | Memulai sesi Connect Link Composio; belum ada baris akun |
| POST /instagram-accounts/complete | Menyelesaikan sesi dan menyimpan identitas dari penyedia; menjawab 409 selama penyedia belum ACTIVE tanpa membuang sesi |
| POST /instagram-accounts/{id}/connection | Membalik status sambung lokal |
| POST /instagram-accounts/{id}/verify | Menyegarkan status verifikasi dari penyedia |
| POST /instagram-accounts/{id}/reconnect | Memulai sesi link baru untuk akun lama |
| PATCH /instagram-accounts/{id}/setup | Menyimpan provinsi dan template pilihan wizard |
| DELETE /instagram-accounts/{id} | Memutuskan akun; `?revoke=1` mencabut di penyedia |
| GET /create-data | Akun terhubung, berita, dan post referensi untuk flow Create |
| GET /news | Membaca artikel satu edisi, terbaru dulu |
| POST /news/refresh | Menyegarkan edisi nasional dan provinsi milik pemanggil; `location` membatasi ke satu provinsi dan `scope: national` hanya menyegarkan edisi nasional; dibatasi 6 panggilan per menit |
| POST /news/{id}/contents | Menyemai Content draft dari satu artikel untuk stance `contra`/`pro`, akun milik pemanggil, dan jumlah slide 1–5; AI dilanjutkan lewat endpoint Content yang sama |
| POST /news/search | Mencari artikel langsung ke halaman pencarian Antara, Kompas, Detik, RSS CNN/CNBC/Kumparan, dan sitemap Narasi; hasil 30 hari yang memuat keyword di-cache 30 menit lalu di-upsert ke `news_items`; dibatasi 6 panggilan per menit |
| POST /instagram-posts/refresh | Mengantrekan refresh post referensi untuk satu provinsi akun; `async` menjawab 202 dengan `status_url`; `location` membatasi ke satu provinsi; provinsi dengan baris kurang dari 6 jam dijawab dari penyimpanan kecuali `force: true`; dibatasi 6 panggilan per menit |
| GET /instagram-posts/refresh/status | Status job refresh post: queued, running, done, atau failed |
| POST /media | Mengunggah foto atau video (MP4/MOV, maksimal 300 MB) dan mengembalikan `path`, URL publik, `kind`, dan `mime` |
| POST /text/rewrite | Menulis ulang satu field wizard sebagai `hook` atau versi `shorten`; mengembalikan teks hasil validasi batas |
| POST /media/proxy | Menyalin gambar publik ke origin ini untuk ekspor kanvas; menjawab path `/storage/...`; host privat ditolak |
| POST /templates | Membuat template kustom milik pemanggil |
| PATCH /templates/{slug} | Memperbarui template milik pemanggil, termasuk template default yang sudah di-seed |
| DELETE /templates/{slug} | Menghapus template milik pemanggil; ditolak bila dipakai akun terhubung |
| POST /templates/analyze | Memecah gambar referensi menjadi layer dinamis individual (`layers[]`) lewat AI Vision dan mendeteksi slot logo wajib unggah (`logo_detected`) |
| POST /templates/refine | Memperbaiki array `layers[]` atau overlay `html`/`css` lewat AI Vision (mendukung gambar referensi opsional) |
| POST /templates/assets | Mengunggah logo/aset gambar template (PNG/WebP/JPEG, maks 5 MB) ke `/storage/media/templates/assets/` dan mengembalikan `path`, `url`, `width`, `height` |
| POST /templates/restore-defaults | Mengembalikan template default yang hilang tanpa menimpa yang sudah diedit |
| POST /contents | Membuat draf baru |
| GET /contents/{id} | Membaca satu konten milik pengguna |
| PATCH /contents/{id} | Menyimpan ulang draf; menulis versi User baru |
| DELETE /contents/{id} | Menghapus satu konten |
| DELETE /contents/bulk | Menghapus beberapa konten sekaligus |
| POST /contents/publish | Membuat jadwal `PENDING`; konten tetap Draft sampai benar-benar terkirim |
| POST /contents/{id}/schedule | Menjadwalkan draf pada waktu pilihan pengguna (`Auto Schedule`); konten tetap Draft sampai terkirim |
| PATCH /contents/{id}/selected-version | Memilih versi teks; job AI tidak pernah memilih sendiri |
| POST /contents/{id}/generations | Antre job teks AI; menerima `scope`, `instructions`, dan `stance` opsional; menjawab 202 |
| GET /contents/{id}/generations/{generation} | Status satu generasi teks |
| POST /contents/{id}/image-generations/batches | Antre batch gambar; menerima `slide_indexes`, `style` opsional, `styles` per slide (`{"2":"anime"}`), dan `replace` untuk menimpa foto yang sudah ada; prompt dibangun per slide dengan gayanya sendiri; menjawab 202 |
| GET /contents/{id}/image-generations/batches/{batch} | Status satu batch gambar |
| GET /image-styles | Katalog gaya gambar dari `ImageStyle::options()` (16 gaya, 4 keluarga), di-cache satu jam |
| GET /publications | Daftar publikasi milik pengguna, terbaru dulu |
| GET /publications/{id} | Satu publikasi beserta percobaannya |
| POST /publications/{id}/cancel | Membatalkan publikasi yang belum dikirim |
| PATCH /publications/{id}/schedule | Memindahkan publikasi `PENDING` ke waktu lain; waktu lampau dan publikasi yang sudah mulai ditolak |
| POST /publications/{id}/reconcile | Menyelesaikan publikasi `UNKNOWN` secara manual |
| POST /sentiment-searches | Mencari post Instagram berdasarkan keyword lewat aktor `themineworks/instagram-keyword-posts-scraper`, menyaring caption, menyaring post berita lewat `NewsGate`, meranking 30 hari terakhir, lalu menyimpan 10 teratas; dibatasi 6 panggilan per menit |
| POST /sentiment-posts/{id}/contents | Membuat atau memakai ulang satu Content draft untuk stance `contra`/`pro`, akun milik pemanggil, dan jumlah slide 1–5; AI dan gambar dilanjutkan lewat endpoint Content yang sama dengan Create |

Rute bulk dan publish didaftarkan sebelum `/contents/{id}` supaya tidak terbaca sebagai id. Seluruh grup memakai middleware `web` dan `auth` dengan pembatas 60 permintaan per menit; `news/refresh` menambah pembatas 6 per menit. CSRF dan sesi berlaku sama seperti halaman. Wizard memakai tiga endpoint berurutan: simpan draf, lalu `publish` untuk terbit sekarang atau `schedule` untuk waktu pilihan pengguna. Target menyimpan `media_urls` yang sama dengan slide versi terpilih, karena guard publikasi memeriksa daftar media milik target.

`POST /instagram-accounts/complete` boleh diulang dengan referensi yang sama selama penyedia belum selesai: balasan 409 tidak menghabiskan sesi, dan sesi baru dihapus setelah identitas tersimpan.

Halaman Schedule memanggil `POST /contents/{id}/schedule` sekali per draf dalam antrean, dengan `scheduled_at` ISO-8601 UTC yang dihitung dari jarak antrean di klien. Jam kartu yang sudah terpasang diubah lewat `PATCH /publications/{id}/schedule`, dan `POST /publications/{id}/cancel` membatalkan publikasi yang belum dikirim.

| Halaman | Rute | Props |
| --- | --- | --- |
| Schedule | `GET /simedia/schedule` | `contents`, `publications`, `accounts`, `lastDay` — sama dengan Content |
| Sentiment | `GET /simedia/sentiment` | `keywords`, `selectedKeyword`, `posts`, `accounts`, `news` — hanya baris dan akun milik pemanggil, tepat 10 post ber-rank, maksimum 8 artikel yang cocok dari 30 hari terakhir |

### Prop Sentiment

`SentimentController` mengirim keyword unik yang punya baris ber-rank, keyword terpilih dari `?keyword=`, maksimum 10 post ber-rank, akun Instagram terhubung, dan maksimum 8 `news_items` yang judul atau ringkasannya memuat keyword dari 30 hari terakhir. Artikel dari cache dipakai sebagai referensi opsional; bila kosong, halaman memanggil `POST /news/search` untuk mencari langsung ke penerbit. Artikel yang belum punya verdict diklasifikasi maksimum 8 per halaman oleh `NewsSentimentClassifier`; kegagalan model menyisakan `Unrated`. Baris artikel juga punya aksi `Generate` yang menyemai Content dari artikel itu sendiri, lalu menjalankan pipeline AI Create. Baris dibentuk `SentimentPostResource`: fakta post, kelas `positive`/`negative`, alasan, dan dua slot `contra`/`pro` berisi `ContentResource` yang sudah memuat versi dan target. Halaman tidak mengambil data kedua; semua yang tampil datang bersama props.

Aktor keyword memakai `APIFY_KEYWORD_ACTOR`; default `themineworks~instagram-keyword-posts-scraper`. Aktor ini berjalan dari kredit Apify free plan (sekitar 2.200 post per $5), bukan mode demo. Request membatasi `includeRelatedKeywords` dan `googleFallback` ke false serta `newerThan` 30 hari. Baris `summary`/`error` aktor dibuang; video disimpan sebagai satu post dengan cover thumbnail, sementara Create tetap tidak menerima video dari referensi ini. Kandidat dibatasi 30 hari terakhir; `NewsGate` membuang iklan, jual beli, undangan acara, dan postingan pribadi sebelum ranking. Skor `likes + 2 × comments`, lalu tanggal terbit terbaru menjadi pemecah seri; hanya 10 teratas disimpan. Pencarian berjalan sinkron dengan batas 120 detik; unduhan cover 10 post memakai satu pool paralel agar tidak melewati batas 30 detik bawaan PHP. Baris lama tanpa Content dihapus, baris dengan Content dipertahankan dengan `rank` null agar draft tetap dapat dibuka dari modul Content.

Pencarian adalah mutasi sinkron. `POST /api/v1/sentiment-searches` menjalankan aktor keyword Apify, membuang post yang caption-nya tidak menyebut keyword sebagai kata utuh, mengklasifikasi hanya post baru, lalu meng-upsert fakta post. `sentiment*` dan kedua tautan Content tidak pernah ditimpa oleh pencarian ulang. Kegagalan scrape dijawab `201` dengan `warning`; kegagalan klasifikasi dijawab `503` sebelum satu baris pun ditulis, dan `503` juga dipakai bila endpoint pembuatan atau penulisan draft gagal. Dua slot menunjuk ke `contents` lewat `contra_content_id` dan `pro_content_id`; endpoint `POST /api/v1/sentiment-posts/{id}/contents` hanya menyemai draft dan menautkannya. Generate teks, pemilihan versi, dan gambar memakai jalur Create yang sudah ada. `stance` disimpan di input generation. `StancePrompt` menyusun system prompt dari tiga blok: `ARGUMENT` per stance (tesis yang dibela atau ditolak, tiga langkah argumen, batas serangan), `EVIDENCE_RULES` yang sama untuk keduanya (boleh menilai, tidak boleh mengarang fakta; pisahkan penilaian dari fakta; setiap slide menyebut satu entitas sumber; tolak salinan kalimat sumber), lalu `VOICE_RULES`/`CAPTION_RULES`/`CtaCopy`. `GenerateContentTextJob::context()` mengirim `story.claim` (kalimat pertama sumber) dan `slide_contexts` yang berbeda per stance: Pro menanyakan tindakan aktor, penerima manfaat, dan syarat yang belum dipenuhi; Contra menanyakan klaim yang ditolak, tuntutan yang belum dijawab, dan bukti yang harus ditunjukkan. Sesudah satu putaran perbaikan, slide yang tidak menyebut satu pun nama, lembaga, tempat, atau angka dari sumber dicatat `TextUniqueness::driftViolations()` dan dilaporkan sebagai peringatan log, bukan kegagalan, supaya draf tetap dapat diaudit. `BannedPhrases` memeriksa frasa klise di headline, pembuka, slide, dan caption; `styleViolations()` juga menolak body cover yang kosong dan body slide di atas 35 kata. Keduanya memakai satu putaran perbaikan lalu berakhir sebagai peringatan, sedangkan body slide isi dan closing yang kosong tetap menggagalkan job. Artikel tidak dipilih di dialog post; panel artikel di halaman menawarkan aksi `Generate` yang menyemai Content dari artikel itu sendiri. Baris milik operator lain dijawab `404`, dan akun yang bukan milik pemanggil atau tidak terhubung ditolak `422`.

### Konvensi API

| Hal | Ketentuan |
| --- | --- |
| Bentuk galat | `{ message, errors? }` bawaan Laravel; validasi mengirim `errors` per kolom |
| Status galat | 401, 403, 404, 409, 422, 429, 500, 503 |
| Paginasi | Tanpa `page`/`per_page`: daftar API dibatasi (`limit` pada `GET /news`, 100 baris pada `GET /publications`). Paginasi halaman Content berjalan di klien, delapan kartu |
| Waktu | ISO-8601 UTC; tampilan WITA |
| Kepemilikan | Sumber daya milik pengguna lain dijawab 404 |
| Idempotensi | Tanpa header khusus. Satu konten hanya punya satu publikasi aktif per akun; state `PENDING`/`SUBMITTING`/`PUBLISHED`/`UNKNOWN` menolak pembuatan ulang |
| Bahasa pesan | Bahasa Inggris |

## 7. Jobs dan penjadwal

| Job | Tugas |
| --- | --- |
| GenerateContentTextJob | Membuat versi teks AI baru lewat gateway; satu percobaan; tidak pernah memilih versi; `CtaCopy` memvalidasi closing copy: menolak sumber berita, artikel, akun lain, URL, handle, dan ajakan engagement |
| GenerateImageBatchJob | Membuat satu batch dan satu gambar per slide; mencoba ulang dengan jeda sampai 30 kali; satu penyedia, tanpa cadangan |
| RefreshInstagramPostsJob | Menjalankan PostRefresher satu provinsi di antrean; status di cache |
| PublishPublicationJob | Mengunci jadwal, memeriksa slide render (`rendered_media_urls`) dan media publik, menerbitkan lewat Composio, mencatat hasil; satu percobaan, tidak pernah diulang otomatis |

| Perintah | Tugas |
| --- | --- |
| publications:process-scheduled | Menjalankan terbit yang sudah waktunya; dijadwalkan tiap menit dengan `withoutOverlapping` |
| accounts:verify | Memeriksa ulang koneksi akun Instagram aktif lewat `InstagramAccountLifecycleService::verify`; dijadwalkan harian pukul 03:00 (`withoutOverlapping`, `onOneServer`) untuk mendeteksi token dicabut/kedaluwarsa sebelum publish gagal; berhenti dan keluar dengan kode 1 saat Composio membalas 429, tanpa mengubah status akun |
| news:refresh | Mengambil feed penerbit; hanya dari terminal, bukan dari penjadwal |
| instagram-posts:refresh | Mengambil post referensi setiap provinsi yang punya akun; `--force` melewati jendela segar 6 jam; tidak dijadwalkan |
| users:create | Membuat akun operator baru (interaktif atau via `--name`, `--email`, `--password`), otomatis mengisi `composio_user_id` dan menanamkan template default |
| users:update | Mengubah `name`, `email`, atau `password` akun operator tanpa mengubah `composio_user_id` maupun data ruang kerja |
| users:delete | Menghapus akun operator secara permanen dengan konfirmasi interaktif (atau `--force`) |

`DatabaseSeeder` otomatis menolak menjalankan seeder demo (`demo@simedia.test`) bila `app()->isProduction()`. Perintah `publications:backfill-urls`, `media:backfill-thumbnails`, `accounts:reconcile`, dan `contents:purge-seed-drafts` masih rencana dan belum ada.

## 8. Integrasi luar

| Layanan | Dipakai untuk | Tool atau endpoint |
| --- | --- | --- |
| Composio | Akun Instagram dan penerbitan | INSTAGRAM_GET_USER_INFO, INSTAGRAM_POST_IG_USER_MEDIA (termasuk `media_type: REELS`), INSTAGRAM_CREATE_CAROUSEL_CONTAINER, INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH, INSTAGRAM_GET_IG_MEDIA |
| Google AI Studio | Seluruh copy wizard, rewrite field, batch teks, dan klasifikasi (`GoogleAiTextGenerator`) | `https://generativelanguage.googleapis.com/v1beta`, model dari `GOOGLE_AI_MODEL`, JSON mode |
| Cloudflare Workers AI | Penyedia gambar | `@cf/black-forest-labs/flux-1-schnell`; satu request JSON per slide berisi `prompt` dan `steps` saja (properti lain ditolak `400`); keluaran selalu 1024×1024 (model tidak menerima lebar/tinggi) sehingga template yang memotong; tanpa reference |
| Apify `apify/instagram-scraper` | Post referensi Pick a post; hashtag provinsi dari `config/regions.php` | `run-sync-get-dataset-items`, `resultsType: posts`, pencarian hashtag saja; `videoUrl` dan cover ikut di item; satu pencarian per provinsi, dan baris segar 6 jam tidak memanggil ulang kecuali `force` |
| Penerbit berita | Artikel dan URL gambar berita (edisi lokal hanya 3 hari terakhir) | RSS Antara, CNN Indonesia, CNBC Indonesia; indeks HTML Kompas; sitemap Detik, Kumparan, Narasi TV. Edisi lokal memakai `ProvinceNewsCollector` lintas sumber, dengan desk Antara sebagai basis. Hanya artikel 3 hari terakhir yang dipertahankan; refresh menggabungkan baris lama yang masih muda dengan kandidat baru, lalu memilih 10 terbaru secara seimbang |

Jerouter dan River sudah dibuang: gambar hanya dibuat lewat Cloudflare Workers AI dan seluruh teks/klasifikasi AI lewat Google AI Studio, tanpa rantai cadangan. Composio, Google AI Studio, dan Cloudflare sudah dipanggil kode. Gambar berita disimpan sebagai URL penerbit, belum diunduh ke penyimpanan simedia; itu bagian dari aturan media di PRD §8 yang masih tertunda. Ketersediaan sumber berita dicatat di `todo.md`.

## 9. Frontend

```text
resources/
  js/
    app.tsx       titik masuk Inertia dan React
    pages/        komponen halaman per rute
    layouts/      shell, sidebar, header, navigasi bawah
    components/
      LocaleProvider.tsx  provider bahasa global (`en`/`id`)
      layout/     header, sidebar, bottom nav, footer, palet perintah
      simedia/    komposisi antarmuka simedia
      ui/         primitif shadcn
    configs/      navigasi, tema, daftar platform, dan fallback katalog template
    hooks/        hook React lintas halaman
    lib/          logika murni dan pemanggil API
      i18n/       tipe locale, helper terjemahan, dan kamus `id`
    types/        tipe data mengikuti props halaman
  css/
    app.css       token Tailwind dan tema
  views/
    app.blade.php berkas Blade akar yang memuat Inertia
```

Tidak ada folder `actions/`: pemanggil API untuk mutasi berada di `lib/` dan di halaman yang memakainya.

### Bahasa antarmuka

`LocaleProvider` dipasang di `app.tsx` di atas `CreateProvider` dan `PageLoadingBoundary`, sehingga dialog Create dan toast ikut berganti bahasa. `useLocale()` mengembalikan `{ locale, setLocale, toggleLocale, t, tText }`. `t` memakai kunci teks Inggris yang bertipe `TranslationKey` dari `lib/i18n/id.ts`; `tText` menerjemahkan teks dinamis yang sudah berbentuk string. Pilihan bahasa disimpan di `localStorage` dengan kunci `simedia.locale`, default `en`, dan `document.documentElement.lang` mengikuti locale. Tombol `ID / EN` berada di `components/layout/Header.tsx`, tepat di kiri `CommandPalette`.

Formatter tanggal dan angka memilih locale dari `simedia.locale`: `Intl.DateTimeFormat` dan `Intl.NumberFormat` memakai `id-ID` saat bahasa Indonesia aktif. Nama merek, `@handle`, data konten, dan teks kanvas template tidak diterjemahkan.

| Rute | Modul |
| --- | --- |
| /simedia/home | Dashboard |
| /simedia/content | Content |
| /simedia/accounts | Accounts, sekaligus callback penghubungan akun |
| /simedia/schedule | Schedule |
| /simedia/analytics | Analytics |
| /simedia/batch | Batch |
| /simedia/sentiment | Sentiment |

Awalan rute memakai `/simedia`, sama dengan nama sistem, sehingga kode dan alamat tidak memakai nama lama.

Tujuh rute halaman di atas adalah seluruh halaman frontend yang terpasang. Create bukan rute: `CreateProvider` di `AppLayout` membuka flow sebagai dialog di halaman mana pun, dengan state `?create=1` dan `&draft=<id>`. Detail akun, onboarding lokasi, onboarding template, dan callback juga dialog di halaman Accounts, dan Composio kembali ke `/simedia/accounts?connected_account_id=…`. Rute web berjumlah sebelas: tujuh halaman itu, rute `/` yang mengalihkan ke `/simedia/home`, `login` GET, `login` POST, dan `logout` POST. Tidak ada rute `/simedia/publication` maupun `/simedia/content/{id}`.

### Prop Analytics

`POST /api/v1/analytics/refresh` menyegarkan insights publication milik pemanggil hanya saat tombol Analytics ditekan. Hanya publication `PUBLISHED` dengan `external_post_id` yang diproses; `INSTAGRAM_GET_IG_MEDIA_INSIGHTS` memberi total lifetime, lalu delta terhadap `post_metrics` yang sudah ada ditulis ke baris hari ini. Cooldown 1 menit per publication mencegah panggilan ganda. Tidak ada scheduler atau polling metrik.
Halaman Analytics menerima prop `series` berupa peta akun ke titik harian, ditambah kunci `all` untuk gabungan. Setiap seri berisi tepat 90 titik, berakhir pada `lastDay`; hari tanpa metrik bernilai nol, bukan hilang, supaya grafik memegang slotnya dan `All time` tidak menarik hari dari luar jendela. Metrik yang lebih lama dari 90 hari tidak dikirim. Akun yang belum punya metrik tidak mendapat kunci, sehingga kartu grafik menampilkan keadaan kosong.

### Alur Content di frontend

Rute `/simedia/content` menerima `contents`, `publications`, `accounts`, dan `lastDay` sebagai props dari `ContentController`; tidak ada data contoh di sisi klien. `buildPublicationGrid` di `lib/content-grid.ts` memisahkan draf dari publikasi dan memilih satu percobaan per konten; `STATE_LABEL` memberi label status. Halaman memegang tab, jumlah baris yang terlihat (`PAGE_SIZE = 8`), filter akun/platform/rentang, dan id yang sedang dibuka di dialog. Tab `All` merender `DraftStrip` di atas `ContentGrid`; tab `Published` dan `Drafts` merender `ContentGrid` yang sama. Setiap `GridRow` membawa `content`-nya, dan `ContentGrid` menggambar tile lewat `ContentPreview`, sehingga kartu kisi, kisi Analytics, strip draf, dan dialog detail menampilkan post yang sama — template dengan teksnya, bukan foto sumber. `ContentDetailDialog` menampilkan detail dari baris yang dipilih.

Tidak ada rute detail. Detail konten adalah dialog di halaman yang sama. Hapus dan terbit memanggil `DELETE /api/v1/contents/bulk` dan `POST /api/v1/contents/publish` lewat `fetch`, karena kedua endpoint membalas JSON; setelah berhasil halaman memanggil `router.reload()` sehingga daftar tidak pernah berbeda dari data server.

### Alur Create di frontend

Rute `/simedia/content/create` merangkai tiga tahap di `pages/create.tsx`: setup, proses AI, dan wizard. Tahap disimpan sebagai `Stage` di state halaman; tidak ada rute terpisah per tahap. Empat pertanyaan pembuka (akun, mode, sumber, referensi) adalah langkah di dalam satu dialog `CreateSetupDialog`, bukan empat dialog.

| Tahap | Komponen | Lebar | Kapan muncul |
| --- | --- | --- | --- |
| `setup` | `create/CreateSetupDialog` | 510px, 920px pada langkah referensi | Selalu, pertama; berisi langkah `account`, `how`, `source`, `reference` |
| `ai-process` | `create/AiProcessView` | 770px | Bila mode `ai` dan referensi dipilih, bukan Start from scratch |
| `wizard` | `wizard/CreateWizard` | 510px dan 770px | Terakhir |

| Aturan | Ketentuan |
| --- | --- |
| Langkah setup | `account`, `how`, `source`, `reference`; pilihan Manual memendekkan jalur menjadi `account` lalu `how`; indikator langkah memakai milik wizard lewat `flowSteps`/`flowSetupCount` |
| Satu pertanyaan per layar | Tiap layar menanyakan satu hal dan bernomor sendiri; `Next` baru aktif setelah langkah itu dijawab |
| Data berita | `NewsItem[]` dikirim `CreateController` sebagai props dan hanya diisi `news:refresh` atau `POST /api/v1/news/refresh`; seeder tidak mengisi edisi mana pun |
| Sumber template | Template default dan kustom berasal dari tabel `templates` lewat `DefaultTemplateSeeder`; `configs/templates.ts` hanya fallback kompatibilitas untuk draf lama dan test |
| Penyambungan referensi | `draftSeedForReference` di `lib/wizard.ts` mengubah pilihan menjadi `Partial<WizardDraft>` |
| Masuk ke wizard | `CreateWizard` menerima `initialDraft`; tanpa `startAt` draf berisi membuka tahap Detail |
| Tahap awal wizard | `startAt` memaksa tahap pembuka; hasil generate memakai `startAt={0}` agar mendarat di Media |
| Tahapan generate | `AI_PROCESS_STAGES` dan `aiProcessProgress` di `lib/ai-process.ts`; indeks tahap dibaca dari status server, bukan timer |
| Alur AI | `useAiGeneration` di `lib/use-ai-generation.ts`: simpan draf → `POST /contents/{id}/generations` → pilih versi → `POST /contents/{id}/image-generations/batches` |
| Draf hasil generate | Teks dari `output` generasi, media dari batch gambar; slide tanpa hasil pakai gambar referensi |
| Simpan draf | `POST /api/v1/contents` untuk draf manual, `PATCH /api/v1/contents/{id}` untuk draf yang dibuat alur AI; retry generasi memakai PATCH draf yang sama |
| Simpan lalu terbit | `Publish now` menyimpan draf lalu memanggil `POST /api/v1/contents/publish`; `Schedule` menyimpan lalu memanggil `POST /api/v1/contents/{id}/schedule` dengan waktu UTC |
| Sumber berita | `buildSavePayload` mengirim `news_source` dan `news_url` dari `newsId` draf; `PATCH` tanpa key itu mempertahankan nilai lama |
| Edit draf | `draftFromContent` memulihkan teks pembuka, kategori, teks tiap slide, dan `text_style` dari versi terpilih |
| Batal generasi | `reset()` menaikkan penanda jalan, sehingga jawaban dari generasi yang dibatalkan tidak membuka wizard |
| Unggah media | Foto lokal diunggah dulu ke `POST /api/v1/media`; payload simpan hanya menerima URL `https://` |
| Batas slide | `MAX_SLIDES = 5` dan `clampSlideCount` di `lib/ai-process.ts`; nilai dikoreksi saat diketik |
| Kembali dari Media | `CreateWizard` menerima `onBack`; panah kiri di tahap Media meninggalkan wizard dan kembali ke tahap `setup` |
| Gerbang tiap tahap | `stepComplete` di `lib/wizard.ts` menggerbangi ketiga tahap, termasuk Media yang mensyaratkan 1 gambar atau 2–5 untuk carousel |
| Notice validasi | `missingForStep` di `WizardValidationNotice.tsx` harus mencerminkan `stepComplete`; kolom yang wajib di kedua format disebut sebelum cabang format |

Teks AI, gambar AI, dan publikasi memanggil penyedia sungguhan. Job teks (`GenerateContentTextJob`) menulis versi AI sebagai kandidat dan tidak pernah memilihnya; pemilihan adalah `PATCH /contents/{id}/selected-version`. Job gambar (`GenerateImageBatchJob`) menulis URL ke versi yang sedang dipilih. Tanpa kunci penyedia, keduanya gagal dengan pesan yang menyebut apa yang belum disiapkan, bukan mengaku berhasil.

### Pola data frontend

| Tahap | Alur |
| --- | --- |
| Baca | Pengendali Laravel mengirim data nyata sebagai props, halaman merender |
| Mutasi | Halaman memanggil `fetch` ke `/api/v1` lalu memuat ulang props lewat `router.reload()` |
| Baca sempit | `GET /news` dan `GET /publications` terpasang tetapi belum dipanggil halaman |
| Data contoh | Hanya dari seeder; tidak ada data contoh di `resources/js` |

Halaman tidak pernah mengambil data sendiri saat dirender. Data datang dari pengendali supaya satu sumber kebenaran tetap di backend.

Empat halaman yang menampilkan status publikasi (Content, Schedule, Dashboard, Analytics) memasang `usePublicationWatch` di `resources/js/hooks/`: partial reload tiap 3 detik selama ada baris `PENDING`, `SUBMITTING`, atau `UNKNOWN`, dan berhenti sendiri setelah semua terminal. Halaman Accounts memakai `useAccountsWatch` (5 detik, `only: ['accounts']`, berhenti selama wizard setup terbuka). `useDayRollover` membandingkan `witaDate` sekarang dengan `lastDay` tiap menit dan memuat ulang halaman sekali saat hari berganti, karena setiap jendela 7/30/90 hari dan penanda "hari ini" di kalender ditambatkan ke `lastDay`. Halaman Accounts mengulang `POST /instagram-accounts/complete` yang menjawab 409 setelah 1, 2, dan 4 detik sebelum menyerah; kegagalan akhir memuat ulang props supaya baris yang sudah dibuat penyedia tidak tersembunyi.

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
| Cache | PostgreSQL (`CACHE_STORE=database`, tabel `cache` & `cache_locks`); Redis dimatikan |
| Aplikasi | 127.0.0.1:8010 |
| Aset | Vite dev server, dimuat lewat aplikasi |
| Media publik | Terowongan bernama, HTTPS; belum berjalan, sehingga publikasi nyata belum bisa mengunduh media |

Satu pekerja antrean saja yang boleh berjalan untuk publikasi, agar tidak ada terbit ganda.

## 11. Konfigurasi

| Kelompok | Kunci penting |
| --- | --- |
| Aplikasi | APP_NAME, APP_URL, APP_LOCALE |
| Basis data | DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD |
| Sesi | SESSION_DRIVER, SESSION_LIFETIME, SESSION_SECURE_COOKIE |
| Cache | CACHE_STORE (`database`) |
| Media | FILESYSTEM_DISK. Disk media dibaca lewat `filesystems.media_disk` yang jatuh ke `public`; `MEDIA_DISK`, `MEDIA_PUBLIC_URL`, dan `NEWS_IMAGE_HOSTS` belum dibaca kode |
| Berita | NEWS_FETCH_TIMEOUT, NEWS_FETCH_MAX_BYTES |
| Composio | COMPOSIO_API_KEY, COMPOSIO_BASE_URL, COMPOSIO_AUTH_CONFIG_ID, COMPOSIO_TOOL_VERSION, COMPOSIO_TIMEOUT (identitas pengguna stabil disimpan di kolom `users.composio_user_id`, bukan env) |
| Apify | APIFY_TOKEN, APIFY_BASE_URL, APIFY_INSTAGRAM_ACTOR, APIFY_TIMEOUT, APIFY_POSTS_NEWER_THAN |
| Teks & Klasifikasi AI | GOOGLE_AI_API_KEY, GOOGLE_AI_BASE_URL=https://generativelanguage.googleapis.com/v1beta, GOOGLE_AI_MODEL, GOOGLE_AI_TIMEOUT, GOOGLE_AI_CONNECT_TIMEOUT, GOOGLE_AI_RETRY_ATTEMPTS, GOOGLE_AI_RETRY_DELAY_MS, GOOGLE_AI_TEMPERATURE |
| Gambar | IMAGE_GENERATION_ENABLED, IMAGE_GENERATION_RATE_LIMIT, CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_AI_API_TOKEN, CLOUDFLARE_IMAGE_MODEL=@cf/black-forest-labs/flux-1-schnell |

`CACHE_STORE`, sesi, dan antrean semuanya memakai `database` (PostgreSQL); Redis sudah dimatikan sepenuhnya. `Cache::` dipakai untuk `SimediaCache`, lock publikasi/analytics/rate limiter, sesi koneksi Composio sementara, dan status refresh post.

Rahasia hanya boleh berada di `.env`. Rahasia tidak boleh masuk dokumen, log, atau commit.

## 12. Batas

- Dokumen ini tidak memuat keputusan produk; keputusan produk berada di `PRD.md`.
- Perubahan kontrak API harus dicatat di dokumen ini sebelum dipakai frontend.
- Nama tabel lama sengaja dipertahankan pada tahap ini. Rute halaman tidak demikian: `/simedia/publication` dan `/simedia/content/{id}` sudah dihapus.
- **Keamanan sesi & cache browser:** `HandleInertiaRequests` menetapkan `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache`, dan `Expires: 0` pada seluruh respons pengguna terautentikasi; `LoginController::destroy` memanggil `Inertia::clearHistory()` dan mengembalikan `Inertia::location(route('login'))` untuk permintaan Inertia agar tombol Back tidak memulihkan halaman terlindungi dari history/bfcache.
- **Avatar akun lokal & hapus akun permanen:** `AccountAvatarMirror` menyalin foto profil Instagram ke disk `public` (`/storage/avatars/...`) saat connect, verify, dan reconnect, serta menahan URL CDN bertanda tangan (`*.cdninstagram.com`, `*.fbcdn.net`) di `InstagramAccount::publicProfilePictureUrl()` agar browser tidak memicu HTTP 403 dari URL kedaluwarsa. Dialog detail akun menyediakan tombol manual `Verify connection` (`POST /api/v1/instagram-accounts/{id}/verify`) saat terhubung, serta tombol `Delete account` (`DELETE /api/v1/instagram-accounts/{id}?purge=1`) saat terputus yang menghapus sesi di Composio lewat `deleteConnectedAccount` (idempoten pada `404`), avatar lokal, dan baris akun (menolak `409` bila masih terhubung; riwayat publikasi & metrik tetap aman via `nullOnDelete`).
- **Definisi pos terbit seragam:** Dashboard, Content, dan Analytics menghitung pos `Published` hanya untuk publikasi berstatus `PUBLISHED`, sementara total `All` / donat menghitung seluruh konten milik pengguna tanpa filter `draft_ready_at`.
