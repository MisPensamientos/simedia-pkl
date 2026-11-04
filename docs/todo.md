# Status pekerjaan simedia

Dokumen ini adalah sumber kebenaran status. Setiap baris harus bisa dibuktikan: commit, nama test, atau perintah yang dijalankan.

Keterangan status: `[x]` selesai dengan bukti, `[ ]` belum, `[!]` terhambat menunggu keputusan atau sumber daya, `[-]` di luar cakupan.

Terakhir diperbarui: 2026-11-04, pada commit `d007373`.

## 1. Ringkasan

| Hal | Keadaan |
| --- | --- |
| Test | `php artisan test --compact`: **286 lulus**, 1.976 assertion |
| Type check, lint, build | `tsc --noEmit`, `eslint resources/js`, `npm run build` — bersih |
| Berkas test / berkas frontend | 55 berkas test, 99 berkas `.ts`/`.tsx` |
| Halaman | Lima: Dashboard, Content, Create, Accounts, Analytics, plus login |
| Rute API | 20 rute `api/v1`, semuanya di balik `auth` |
| Cabang | `main` |
| Tag | `v0.1.0` (lama). Tidak ada tag untuk pekerjaan hari ini |
| Sinkronisasi remote | **`main` 64 commit di depan `origin/main`; belum pernah di-push** |
| Worker antrean | **Tidak berjalan** — lihat §6 |
| Penjadwal | **Tidak berjalan** — lihat §6 |

## 2. Aturan yang mengikat

Berlaku untuk semua pekerjaan, termasuk agen.

- Teks UI bahasa Inggris. Komentar kode bahasa Inggris. Dokumen dan commit message bahasa Indonesia.
- Commit memakai Conventional Commits, diakhiri `Co-Authored-By: Claude Code <noreply@anthropic.com>`.
- Hanya primitif shadcn di `resources/js/components/ui`; primitif baru butuh persetujuan Product Owner.
- Hanya ikon Phosphor (`@phosphor-icons/react`).
- Hanya token desain. Tanpa warna mentah, ukuran huruf di luar skala, atau radius sembarang. Pengecualian: kanvas template, yang memang permukaan tetap 1080px dan tidak ikut tema.
- `PRD.md`, `workflow.md`, `skill.md`, `README.md`, `AGENTS.md` hanya boleh diubah Product Owner.
- Jangan membaca, menyalin, atau meng-commit `.env`, `.env.local`, atau sesi API.
- Jangan menghapus test backend.
- TDD: tulis test, lihat gagal, implementasi, lihat lulus. Jangan mengklaim hasil tanpa menjalankan perintahnya.
- Gerbang sebelum commit: `php artisan test --compact`, `npx tsc --noEmit`, `npx eslint resources/js`, `npm run build`, `vendor/bin/pint --dirty --format agent`.

## 3. Modul frontend

| Modul | Status | Catatan |
| --- | --- | --- |
| Dashboard | [x] | Strip perhatian, empat KPI, donut, bar 14 hari, daftar terbit terbaru |
| Content | [x] | Kisi 4:5, tab, paginasi, dialog detail, aksi hapus |
| Create | [x] | Mode, sumber, pilih referensi, wizard tiga langkah, AI |
| Accounts | [x] | Tabel, KPI, dialog detail, wizard setup |
| Analytics | [x] | Empat KPI, dua grafik, kisi pos terverifikasi |
| Audit PO per modul | [!] | Menunggu Product Owner |

### 3a. Create

| Butir | Status | Bukti |
| --- | --- | --- |
| Mode Manual dan Generate with AI | [x] | `CreateModeDialog` |
| Sumber artikel dan Instagram | [x] | `CreateSourceDialog`, jumlah slide 1–5, cakupan nasional/lokal |
| Pilih referensi berbentuk kartu feed | [x] | `CreatePickDialog`, strip gulir horizontal |
| Wizard tiga langkah terkunci | [x] | `CreateWizard`, `WizardStepNav`, `stepComplete` |
| Kanvas template dengan aksen per template | [x] | `TemplateSlide` menulis `--template-accent`, `--template-tag-bg`, `--template-footer-bg` |
| Latar sintetis berlabel pada pratinjau | [x] | `syntheticBackdrop`, label `Synthetic backdrop` |
| Simpan draf lewat API | [x] | `apiRequest` lalu `router.visit('/simedia/content')` |
| Generasi teks AI | [x] | `useAiGeneration`, `GenerateContentTextJob`, gateway 9router |
| Generasi gambar AI | [x] | `GenerateImageBatchJob`, Cloudflare `flux-1-schnell` |
| Batas tunggu generasi | [x] | `GENERATION_WAIT_MS` 3 menit, pesan menyebut worker antrean |
| Draft mewarisi template akun | [x] | `emptyDraft(accountName, templateId)` |
| Tombol refresh berita | [ ] | Lihat §5 butir 1 |
| Keadaan memuat dan galat pada alur Create | [ ] | Keadaan kosong ada; memuat dan galat belum |
| Audit ukuran 375, 768, 1280, 1440 | [ ] | Diperiksa 390 dan 1440 |
| Audit modul Create | [!] | Menunggu PO |

### 3b. Content

| Butir | Status | Bukti |
| --- | --- | --- |
| Kisi 4:5 dan strip draf | [x] | `ContentGrid`, `DraftStrip`, `MediaTile` |
| Tab All, Published, Drafts dengan jumlah | [x] | `ContentTabs` |
| Paginasi delapan kartu | [x] | `PAGE_SIZE = 8` |
| Dialog detail dengan carousel | [x] | `ContentDetailDialog`, `SlideTrack`, `SlideDots`, `useSlideSwipe` |
| Semua draf tampil, selesai atau belum | [x] | `ContentController` tanpa saringan `draft_ready_at`; test `the content page lists unfinished drafts as well as finished ones` |
| Pratinjau menggambar template, bukan foto sumber | [x] | `ContentPreview`; test `ContentPreviewTest` |
| Array bersarang pada props | [x] | `ContentResource` me-resolve `versions`/`targets`; test `nested collections reach the page as arrays` |
| Hapus draf dan hapus massal | [x] | `DELETE /api/v1/contents/{id}`, `DELETE /api/v1/contents/bulk`; UI memanggil lewat `fetch` lalu `router.reload()` |
| Pencarian dan filter akun | [ ] | Belum ada; tab hanya membagi draf dan terbit |
| Aksi publish, schedule, cancel, reconcile dari UI | [!] | Rute API ada; UI belum memanggilnya |
| Audit ukuran 375, 768, 1280, 1440 | [ ] | Diperiksa 390, 640, 700, 767, 1440 |
| Audit modul Content | [!] | Menunggu PO |

### 3c. Accounts

| Butir | Status | Bukti |
| --- | --- | --- |
| Tabel Account, Location, Status | [x] | `pages/accounts.tsx` |
| Tiga KPI | [x] | Total, Connected, Disconnected |
| Dialog detail dengan carousel template | [x] | `AccountDetailDialog`, `AccountTemplateCarousel` |
| Hubungkan akun lewat Composio | [x] | `POST /api/v1/instagram-accounts`, callback ke `/simedia/accounts` |
| Putuskan akun tanpa gagal saat provider menolak revoke | [x] | `disconnect()` menangkap 400 Instagram, `external_status` tetap jujur |
| Wizard setup dua langkah | [x] | `AccountSetupWizard`, `AccountLocationStep`, `AccountTemplateStep` |
| Katalog 38 provinsi | [x] | `config/regions.php`, `ProvinceCatalogueTest` |
| Reconnect meminta setup ulang | [x] | `completeConnection` mengosongkan `location` dan `template_id` |
| Sesi koneksi tidak dikunci ke id dari respons link | [x] | `pendingKey` per pengguna; test `a completed session accepts the reference the provider actually issued` |
| Audit modul Accounts | [!] | Menunggu PO |

### 3d. Analytics dan Dashboard

| Butir | Status | Bukti |
| --- | --- | --- |
| Empat KPI, dua grafik, pemilih akun | [x] | `AnalyticsKpiRow`, `AnalyticsChart`, `AnalyticsViewsChart` |
| Kisi pos dengan metrik saat hover | [x] | `MediaTile` dengan prop `stats` |
| Metrik tidak tersedia ditandai, bukan nol | [!] | Menunggu sumber metrik nyata (PRD §11) |
| Dashboard satu snapshot | [x] | `lib/dashboard.ts` |
| Strip perhatian hanya saat ada kegagalan | [x] | Mengembalikan `null` saat `count === 0` |
| Audit PO Analytics dan Dashboard | [!] | Menunggu PO |

## 4. Modul backend

| Modul | Status | Catatan |
| --- | --- | --- |
| Fondasi | [x] | Autentikasi sesi, limiter, rute terlindungi, binding milik pengguna (404, bukan 403) |
| Content | [x] | Store, update, hapus, hapus massal, pilih versi, publish |
| Create | [x] | Draf disimpan lewat API; media diunggah ke `POST /api/v1/media` |
| Accounts | [x] | Composio: connect, complete, verify, reconnect, setup, disconnect |
| Berita | [x] | `news:refresh` menulis `news_items`; lihat §5 butir 1 |
| AI teks | [x] | `RiverTextGenerator` lewat gateway OpenAI-compatible |
| AI gambar | [x] | `CloudflareImageGenerator`, `ImageDraftWriter`, `ImageBatchRateLimiter` |
| Publikasi | [!] | Rute jadwal dan percobaan ada; pengiriman ke Instagram belum dibuktikan |
| Metrik | [!] | `post_metrics` ada; sumbernya masih data contoh |

### 4a. Sumber berita

| Hal | Status | Bukti |
| --- | --- | --- |
| Antara, CNN Indonesia, CNBC Indonesia | [x] | Ketiganya menjawab RSS asli dengan gambar per item |
| Kompas, Detik, Kumparan, Narasi | [!] | Tidak bisa dijangkau: Kompas 403 minta API key, Detik reset koneksi, Kumparan 404, Narasi halaman challenge Cloudflare. Hostnya tetap dikenali normalizer agar baris lama tetap resolve |
| Identitas baris: url + edisi | [x] | Indeks unik `COALESCE(location_id, '')`; di SQL dua `NULL` tidak pernah sama |
| Edisi lokal per provinsi akun | [x] | Satu edisi per provinsi tempat akun terhubung; dibaca dari desk Antara provinsi itu saja |
| Tidak mencampur nasional dan lokal | [x] | Edisi lokal tidak pernah membaca kabel nasional |
| Provinsi tanpa desk tidak dapat edisi lokal | [x] | `provinceCandidates()` mengembalikan `[]` |
| Kata kunci provinsi mencakup kabupaten/kota | [x] | `config/regions.php`; "Batola" = Barito Kuala |
| Desk Antara terverifikasi hidup | [x] | 32 dari 38 provinsi; DKI Jakarta, Sulawesi Barat, Maluku Utara, Papua Barat Daya, Papua Pegunungan, Papua Selatan tidak punya desk |
| Hasil live terakhir | [x] | Nasional 6, Kalimantan Selatan 8, Sumatera Barat 8 |

## 5. Pekerjaan tertunda

Diurutkan dari yang paling menghalangi.

| # | Butir | Kenapa | Ukuran |
| --- | --- | --- | --- |
| 1 | **Tombol refresh berita di wizard** | `news:refresh` hanya bisa dijalankan dari terminal. Permintaan PO: tanpa penjadwalan, cukup tombol di UI | Sedang |
| 2 | **Worker antrean tidak berjalan** | AI hanya maju bila worker hidup. Tanpa worker, generasi berhenti di `pending` sampai batas tunggu 3 menit | Sedang, lingkungan |
| 3 | **`main` belum di-push** | 64 commit hanya ada di mesin ini | Ringan |
| 4 | `NarasiSitemapParser` jadi kode mati | Hanya dipakai test-nya sendiri setelah Narasi tidak terjangkau | Ringan |
| 5 | Simpan draf lewat UI belum teruji ujung ke ujung | Jalur API dan redirect sudah diverifikasi; pengisian form penuh belum | Ringan |
| 6 | `cover_handle` baris lama kosong | 13 draf lama tampil `@account`; draf baru benar | Ringan, data |
| 7 | Pencarian dan filter akun di Content | Belum ada | Sedang |
| 8 | Aksi publish, schedule, cancel, reconcile dari UI | Rute API ada, UI belum memanggil | Besar |
| 9 | Keadaan memuat dan galat pada Content dan Create | Hanya keadaan kosong yang ada | Sedang |
| 10 | Audit ukuran 375, 768, 1280 | Baru 390, 640, 700, 767, 1440 | Sedang |
| 11 | Provenance Instagram pada payload | `buildSavePayload` belum punya kolom sumber Instagram | Ringan |
| 12 | Post Instagram pada pilih referensi | Masih contoh statis dari `configs/instagram-posts.ts` | Sedang |
| 13 | Skrip tema sebelum tampilan pertama | Ditunda | Ringan |
| 14 | `CommandDialog` di `ui/command.tsx` | Primitif tidak merender akar `Command` | Ringan |
| 15 | Catatan kaki login 4,46:1 | Di bawah ambang 4,5:1 pada tema terang | Ringan |
| 16 | Pilihan tema `system` | Hanya terang dan gelap | Ringan |
| 17 | Pengguna yang sudah masuk membuka `/login` | Memantul lewat `/` | Ringan |
| 18 | Footer shell tanpa atribusi lisensi | Butuh keputusan PO | Ringan |
| 19 | Metrik Analytics belum dari API | Menunggu sumber metrik | Besar |
| 20 | Audit PO seluruh modul | Menunggu Product Owner | — |

## 6. Lingkungan

| Hal | Status | Catatan |
| --- | --- | --- |
| Aplikasi berjalan | [x] | `artisan serve` di 127.0.0.1:8010 |
| Aset Vite | [x] | Build lulus; dev server dijalankan `npm run dev` |
| Database | [x] | PostgreSQL 18.6 lewat compose simedia (`simedia-postgres`, 127.0.0.1:5432); SQLite hanya untuk test |
| Cache | [x] | Redis 8.2.10 lewat compose simedia (`simedia-redis`, 127.0.0.1:6379), `CACHE_STORE=redis`; sesi dan antrean tetap `database` |
| Worker antrean | [ ] | Tidak ada proses `queue:work`/`queue:listen` |
| Penjadwal | [ ] | `schedule:run` tidak berjalan. `routes/console.php` hanya menjadwalkan `publications:process-scheduled` |
| Gateway AI | [x] | 9router di `http://localhost:20128/v1`, 44 model, generasi ±1 detik |
| Image provider | [x] | Cloudflare `flux-1-schnell`, ±4 detik, keluaran 1024×1024 (persegi; template yang memotong) |
| Terowongan media publik | [ ] | Instagram menarik media dari URL publik |

`composer dev` menyalakan server, `queue:listen`, dan Vite sekaligus. Menjalankan `artisan serve` saja tidak menyalakan worker.

## 7. Tidak termasuk tahap ini

Peran admin dan alur peninjauan; situs publik dan SEO; panel Template dan CRUD template; Reels dan Story; terbit otomatis tanpa memilih waktu; koneksi akun selain Instagram; metrik selain Instagram; pelanggan, komentar, pembayaran, pemberitahuan.

## 8. Catatan

| Hal | Isi |
| --- | --- |
| Sumber backend | `D:\Projects\narvia-v1`, hanya dibaca |
| Sumber fondasi frontend | `D:\Projects\narvia-v2\frontend`, hanya dibaca |
| Sumber modul frontend | `D:\Projects\narvia-v1-fe`, hanya dibaca |
| Sumber dokumentasi | `D:\Projects\narvia-v2\docs`, ditulis ulang |
| Folder `public/mock` | Tinggal empat berkas PNG merek; SVG contoh sudah dihapus |
| Data contoh | Seeder untuk user, akun, konten, berita, dan metrik |
| Alat audit visual | Playwright; artefak `.impeccable` dan `.taste-skill` diabaikan git |
| `.env` dan `.env.local` | Tidak boleh dibaca untuk dokumen, disalin, atau di-commit |
