# Status pekerjaan simedia

Dokumen ini mencatat status pekerjaan. Seluruh status dibangun dari nol; tidak ada status dari sistem sebelumnya yang dibawa.

## 1. Ringkasan

| Hal | Keadaan |
| --- | --- |
| Dokumentasi awal | Ditulis dan di-commit |
| Fondasi frontend | Selesai: shell, tema, dan halaman login |
| Modul frontend | Berjalan; Create sudah punya alur mode, sumber, dan wizard, Publication sudah punya prototipe |
| Fondasi backend | Selesai: autentikasi sesi, limiter, rute terlindungi |
| Modul backend | Belum mulai |
| Integrasi ujung ke ujung | Belum mulai |
| Backend berjalan | Ya, di 127.0.0.1:8010 |
| Frontend berjalan | Ya, satu aplikasi dengan backend |
| Tag rilis | `v0.1.0` pada commit `c63a5b8` |

Keterangan status: `[x]` selesai dengan bukti, `[ ]` belum, `[ ] terhambat` menunggu keputusan atau sumber daya, `[ ] tidak termasuk` di luar cakupan tahap ini.

## 2. Dokumentasi

| Butir | Status | Bukti |
| --- | --- | --- |
| README.md | [x] | Ditulis |
| PRD.md | [x] | Ditulis |
| architecture.md | [x] | Ditulis |
| design.md | [x] | Ditulis |
| workflow.md | [x] | Ditulis |
| skill.md | [x] | Ditulis |
| todo.md | [x] | Ditulis |
| AGENTS.md dan CLAUDE.md | [x] | Menunjuk ke docs/README.md |
| Audit dokumen oleh Product Owner | [ ] | Belum |
| Perbaikan hasil audit dokumen | [ ] | Menunggu audit |
| Commit dokumen | [x] | Commit `e560530`, `22904ab`, `beafa04` |

## 3. Fondasi frontend

| Butir | Status | Bukti |
| --- | --- | --- |
| Kerangka Inertia dan Vite | [x] | Commit `b3bb1fd` |
| Token warna, tipografi, dan radius | [x] | Commit `7e697fc` |
| Empat huruf variabel dari Fontsource | [x] | Commit `7e697fc` |
| Komponen shadcn dan komposisi simedia | [x] | Commit `4b95f50`, 19 primitif dan 5 komposisi |
| ESLint dan skrip typecheck | [x] | Commit `4b95f50` |
| Ganti nama menjadi simedia pada kode | [x] | Rute `/simedia`, kelas `Simedia*`, folder `components/simedia` |
| Terjemahkan teks shell ke bahasa Inggris | [x] | Commit `1e1e3d1` |
| Sidebar enam tujuan | [x] | Commit `1e1e3d1`, rel melebar saat hover |
| Navigasi bawah lima slot dan menu More | [x] | Commit `1e1e3d1` |
| Palet perintah dengan enam tujuan | [x] | Commit `1e1e3d1` |
| Ikon dan label tetap saat rel membuka | [x] | Commit `047945c`, nol pergeseran terukur |
| Tema terang dan gelap | [x] | `ThemeProvider` di `AppLayout`; pilihan pengguna disimpan |
| Skrip tema sebelum tampilan pertama | [ ] | Ditunda ke Task 5b |
| Kepala halaman dan keadaan kosong dasar | [x] | `SimediaPageHeader`, `SimediaEmptyState` |
| Halaman login | [x] | Commit `c63a5b8`; `h1`, fokus, pengumuman galat |
| Type check, lint, dan build lulus | [x] | 20 test, tsc, eslint, build |
| Audit fondasi | [ ] | Menunggu Product Owner |

## 4. Modul frontend

| Modul | Status |
| --- | --- |
| Content | [ ] |
| Create | [ ] |
| Accounts | [ ] |
| Publication | [ ] |
| Analytics | [ ] |
| Dashboard | [ ] |

Setiap modul dinilai selesai hanya setelah: prototipe jadi, empat keadaan tampil, tiga ukuran layar lulus, type check, lint, dan build lulus, lalu putusan sesuai dari Product Owner.

### 4a. Progres Create

| Butir | Status | Bukti |
| --- | --- | --- |
| Tipe, aturan langkah, dan data contoh wizard | [x] | Commit `b4f59f4` |
| Primitif wizard dan slider ukuran teks | [x] | Commit `222e108` |
| Langkah Media | [x] | Commit `6d536ea` |
| Langkah Detail dengan kanvas dan kolom teks | [x] | Commit `5e80c27` |
| Langkah Publication tiga lajur | [x] | Commit `ca52d27` |
| Wizard media, detail, dan publikasi dikunci | [x] | Commit `83d0c08` |
| Tahap mode dan pilih akun | [x] | Commit `4b20a86` |
| Tahap pilih sumber berita dan Instagram | [x] | Commit `f3afac9`; `CreateSourceDialog`, 510px |
| Tahap pilih artikel atau post dengan kotak gulir horizontal | [x] | Commit `f3afac9`; `CreatePickDialog`, 770px |
| Penyambungan referensi ke draf | [x] | Commit `f3afac9`; `draftSeedForReference`, `initialDraft` |
| Mode `Generate with AI` aktif | [x] | Commit `f3afac9`; memakai wizard dengan draf terisi |
| Jumlah slide 1–5 di tahap pemilihan sumber | [x] | Belum di-commit; `clampSlideCount`, `MAX_SLIDES` |
| Tahap proses generate lima langkah | [x] | Belum di-commit; `CreateAiProcessDialog` 770px |
| Hasil generate mengisi media dan teks draf | [x] | Commit `e840c2d`; mendarat di Media |
| Setiap slide pada draf hasil generate terisi | [x] | Commit `83d2c00`; lima poin contoh, kategori, dan CTA slide penutup |
| Baris Slides selebar konten di tahap pemilihan sumber | [x] | Belum di-commit; label kiri, input menempel tepi kanan |
| Kartu pertama strip referensi tidak mepet | [x] | Belum di-commit; `scroll-pl-5` pada strip |
| Kembali dari tahap Media ke tahap pembuka | [x] | Commit `5049643`; prop `onBack` di `CreateWizard` |
| Gerbang Media tanpa gambar | [x] | Commit `5049643`; `stepComplete` berlaku di ketiga tahap |
| Cover title dan Hashtags wajib di kedua format | [x] | Commit `5049643`; notice menyebut kolom sebelum cabang format |
| Latar kolom isian Detail satu warna | [x] | Commit `d35c582`; `bg-muted` pada tiga input dan `TextField` |
| Empat keadaan data pada alur Create | [ ] | Keadaan kosong ada pada pilih artikel dan daftar akun; keadaan memuat dan galat belum |
| Audit ukuran 375, 768, 1280, dan 1440 | [ ] | Diperiksa 390 dan 1440; 768 dan 1280 belum |
| Dialog Create tidak tertutup oleh klik di luar | [x] | Commit `ba99f35`; `disablePointerDismissal` pada enam dialog |
| Kartu referensi berbentuk kartu feed dengan kaki sejajar | [x] | Belum di-commit; gambar 4:3, tiga baris judul, waktu relatif dan sumber |
| Type check, lint, dan build | [x] | 54 test, 294 assertion, tsc, eslint, build lulus |
| Audit modul Create | [ ] | Menunggu Product Owner |

### 4b. Progres Publication

| Butir | Status | Bukti |
| --- | --- | --- |
| Data contoh konten dan publikasi | [x] | Commit `c134471`; `mock/publication.ts`, 5 draf dan 6 baris publikasi |
| Helper waktu relatif dipakai bersama | [x] | Commit `c134471`; `lib/relative-time.ts`, dipakai `CreatePickDialog` |
| Model kisi tanpa duplikat per konten | [x] | Commit `cea54dc`; `buildPublicationGrid`, `findPublicationRow` |
| Strip draf bergulir horizontal | [x] | Commit `e304f44`; kartu 212px, `snap-x`, `scroll-pl-1` |
| Bento publikasi dengan kartu terbaru besar | [x] | Commit `1415015`; empat kolom, sel 279px, kartu `2×2` 570px |
| Halaman Publication menyusun dua bagian | [x] | Commit `6f15910`; `pages/publication.tsx` |
| Halaman detail konten dan rutenya | [x] | Commit `eed31cf`; `/simedia/content/{id}`, `whereNumber('id')` |
| Rel gambar mini dan papan ketik pada detail | [x] | Commit `eed31cf`; `tablist` dengan satu tab di urutan Tab |
| Gambar detail muat dalam satu layar | [x] | Commit `8b330c0`; batas lebar kolom media |
| Type check, lint, dan build | [x] | 68 test, 398 assertion, tsc, eslint, build lulus |
| Filter dan paginasi publikasi | [ ] | Tertunda |
| Aksi publish, schedule, cancel, dan reconcile | [ ] | Tertunda; belum ada backend |
| Keadaan memuat dan galat Publication | [ ] | Tanpa backend tidak ada yang bisa memicunya |
| Kisi kartu pada halaman `content.tsx` | [ ] | Tertunda |
| Rute `content/{id}` pada `AGENTS.md` | [ ] | `AGENTS.md` menyebut sembilan rute frontend; rute ini yang kesepuluh, hanya Product Owner yang boleh mengubah berkas itu |
| Audit ukuran 375, 768, 1280, dan 1440 | [ ] | Diperiksa 390, 768, 1024, dan 1440; 375 dan 1280 belum |
| Audit modul Publication | [ ] | Menunggu Product Owner |

## 5. Modul backend

| Modul | Status | Catatan |
| --- | --- | --- |
| Fondasi API | [x] | Autentikasi sesi, limiter, rute terlindungi; commit `5ef5bd3` |
| Content | [ ] | |
| Create | [ ] | |
| Accounts | [ ] | |
| Publication | [ ] | |
| Analytics | [ ] | Tool metrik belum terbukti tersedia |
| Dashboard | [ ] | |

## 5a. Pekerjaan tertunda

| Butir | Alasan |
| --- | --- |
| Skrip tema sebelum tampilan pertama | Ditunda agar halaman login tidak berubah saat audit berjalan |
| Pengguna yang sudah masuk membuka `/login` | Masih memantul lewat `/` alih-alih langsung ke `/simedia/home` |
| `CommandDialog` di `ui/command.tsx` | Primitif tidak merender akar `Command`; palet memakai pembungkus sebagai jalan pintas |
| Footer shell | Dipakai tanpa atribusi lisensi sumber; perlu keputusan Product Owner |
| Pilihan tema `system` | Hanya terang dan gelap yang bisa dipilih; belum ada pemilih `system` |
| Catatan kaki login 4,46:1 | Di bawah ambang 4,5:1 pada tema terang |
| Pesan terkunci tanpa sisa detik | "Wait a moment" menyembunyikan angka yang diketahui server |
| Teks AI pada Create | Tahap proses hanya memajukan lima tahap dengan timer; teks dan gambar berasal dari data contoh |
| Provenance Instagram pada payload | `buildSavePayload` belum punya kolom sumber Instagram; atribusi baru dikirim untuk berita |
| Post Instagram pada pilih referensi | Masih contoh statis `MOCK_INSTAGRAM_POSTS`; belum membaca akun nyata |
| Keadaan gagal pada proses generate | Belum ada; tanpa backend tidak ada yang bisa memicunya |
| Gambar AI pada draf hasil generate | Berasal dari `MOCK_AI_IMAGES`, belum dari antrean batch gambar |
| Keadaan memuat dan galat Publication | Tanpa backend tidak ada yang bisa memicunya; setiap komponen menandai `shortcut:` di komentarnya |
| Filter dan paginasi Publication | Belum ada; strip dan bento menampilkan semua baris contoh |
| Aksi publish, schedule, cancel, dan reconcile | Belum ada; panel detail hanya menampilkan keadaan baris |
| Kolom prompt pada detail konten | Sengaja tidak ada; teks ditulis di wizard Create |

## 6. Integrasi

| Butir | Status |
| --- | --- |
| Implementasi repository memakai API | [ ] |
| Masuk dan sesi memakai API nyata | [ ] |
| Content memakai API | [ ] |
| Create memakai API | [ ] |
| Accounts memakai API | [ ] |
| Publication memakai API | [ ] |
| Analytics memakai API | [ ] |
| Dashboard memakai API | [ ] |
| Alur ujung ke ujung lulus | [ ] |
| Arsip repo sumber | [ ] |

## 7. Lingkungan

| Butir | Status |
| --- | --- |
| PHP 8.6 terpasang | [x] |
| Node 26 terpasang | [x] |
| PostgreSQL dan cache berjalan | [ ] |
| Aplikasi dan aset berjalan di 8010 | [x] |
| Pekerja antrean berjalan | [ ] |
| Penjadwal berjalan | [ ] |
| Terowongan media publik | [ ] |
| Pemeriksaan berkas rahasia sebelum commit | [x] |
| Tag rilis beranotasi | [x] | `v0.1.0` di origin |

## 8. Tidak termasuk tahap ini

| Butir | Status |
| --- | --- |
| Peran admin dan alur peninjauan | [ ] tidak termasuk |
| Situs publik dan SEO | [ ] tidak termasuk |
| Panel Template dan CRUD template | [ ] tidak termasuk |
| Reels dan Story | [ ] tidak termasuk |
| Terbit otomatis tanpa memilih waktu | [ ] tidak termasuk |
| Koneksi akun selain Instagram | [ ] tidak termasuk |
| Metrik selain Instagram | [ ] tidak termasuk |
| Pelanggan, komentar, pembayaran, pemberitahuan | [ ] tidak termasuk |

## 9. Rencana kerja

Rencana kerja adalah catatan agen yang tidak masuk repo. Dokumen ini hanya mencatat status pekerjaan.

| Rencana | Status |
| --- | --- |
| Rancangan sistem | Ada di mesin kerja |
| Rencana fondasi aplikasi | Selesai dijalankan; Task 5b tertunda |
| Rencana fondasi backend | Tidak dipakai; digabung ke fondasi aplikasi |
| Rencana modul Content | Belum dibuat |
| Rencana modul Create | Belum dibuat |
| Rencana modul Accounts | Belum dibuat |
| Rencana modul Publication | Selesai dijalankan; catatan tertunda di §5a |
| Rencana modul Analytics | Belum dibuat |
| Rencana modul Dashboard | Belum dibuat |

## 10. Catatan

| Hal | Isi |
| --- | --- |
| Sumber backend | `D:\Projects\narvia-v1`, hanya dibaca |
| Sumber fondasi frontend | `D:\Projects\narvia-v2\frontend`, hanya dibaca |
| Sumber modul frontend | `D:\Projects\narvia-v1-fe`, hanya dibaca |
| Sumber dokumentasi | `D:\Projects\narvia-v2\docs`, ditulis ulang |
| Perubahan belum di-commit pada repo sumber | Tidak dibawa sebagai status |
| Tool metrik Analytics | Ketersediaan belum dibuktikan |
| Alat audit visual | Playwright sebagai devDependency; artefak `.impeccable` dan `.taste-skill` diabaikan git |
| Middleware `auth` | Terpasang; sempat dilepas sementara untuk review UI lalu dikembalikan |
| `.env` dan `.env.local` | Tidak boleh dibaca untuk dokumen, disalin, atau di-commit |
