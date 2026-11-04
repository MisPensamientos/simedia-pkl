# Status pekerjaan simedia

Dokumen ini mencatat status pekerjaan. Seluruh status dibangun dari nol; tidak ada status dari sistem sebelumnya yang dibawa.

## 1. Ringkasan

| Hal | Keadaan |
| --- | --- |
| Dokumentasi awal | Ditulis dan di-commit |
| Fondasi frontend | Selesai: shell, tema, dan halaman login |
| Modul frontend | Berjalan; Content sudah punya pustaka dengan tab, paginasi, dan dialog detail, Create sudah punya alur mode, sumber, dan wizard |
| Fondasi backend | Selesai: autentikasi sesi, limiter, rute terlindungi |
| Modul backend | Berjalan untuk kelima modul: Accounts, Content, Create, Dashboard, Analytics |
| Integrasi ujung ke ujung | Halaman membaca backend; mutasi konten lewat `/api/v1` |
| Backend berjalan | Ya, di 127.0.0.1:8010 |
| Frontend berjalan | Ya, satu aplikasi dengan backend |
| Data contoh | Pindah dari `mock/` ke seeder; folder `mock/` dihapus, katalog klien tinggal di `configs/` |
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
| Sidebar lima tujuan | [x] | Commit `1e1e3d1`; entri Publication keluar di `14f76ae` |
| Navigasi bawah empat tujuan dan menu More | [x] | Commit `1e1e3d1`; `BottomNav` memakai empat tujuan pertama lalu `More` berisi Analytics |
| Palet perintah dengan lima tujuan | [x] | Commit `1e1e3d1`; entri Publication keluar di `14f76ae` |
| Ikon dan label tetap saat rel membuka | [x] | Commit `047945c`, nol pergeseran terukur |
| Tema terang dan gelap | [x] | `ThemeProvider` di `AppLayout`; pilihan pengguna disimpan |
| Skrip tema sebelum tampilan pertama | [ ] | Ditunda ke Task 5b |
| Kepala halaman dan keadaan kosong dasar | [x] | `SimediaPageHeader`, `SimediaEmptyState` |
| Halaman login | [x] | Commit `c63a5b8`; `h1`, fokus, pengumuman galat |
| Type check, lint, dan build lulus | [x] | 20 test, tsc, eslint, build |
| Audit fondasi | [ ] | Menunggu Product Owner |

## 4. Modul frontend

| Modul | Status | Catatan |
| --- | --- | --- |
| Content | [ ] | Prototipe ada |
| Create | [ ] | |
| Accounts | [ ] | Prototipe ada; branch `feat/modul-accounts` sudah di-merge |
| Publication | [ ] tidak termasuk | Digabung ke Content |
| Analytics | [ ] | |
| Dashboard | [ ] | |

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
| Cakupan nasional dan lokal pada artikel dan Instagram | [x] | Commit `329ec5e`; `scope` di kedua tipe, saringan di dialog pilih |
| Jadwal publikasi di langkah Publication | [x] | Belum di-commit; switch `Schedule content`, kolom Date dan Time, tombol `Publish now` |
| Type check, lint, dan build | [x] | 82 test, 464 assertion, tsc, eslint, build lulus |
| Audit modul Create | [ ] | Menunggu Product Owner |

### 4b. Progres Content

| Butir | Status | Bukti |
| --- | --- | --- |
| Helper waktu relatif dipakai bersama | [x] | Commit `c134471`; `lib/relative-time.ts`, diisi dari `pages/content.tsx` lalu dipakai `DraftStrip` dan dialog |
| Model kisi tanpa duplikat per konten | [x] | Commit `cea54dc`; `buildPublicationGrid` dan `findPublicationRow` di `lib/content-grid.ts` |
| Pemindahan model publikasi ke Content | [x] | Commit `f789219`; `mock/content.ts`, `lib/content-grid.ts`, `components/simedia/content/`; saat `f789219` masih tertinggal `ContentDetail.tsx` di `publication/`, dihapus `14f76ae` |
| Data contoh tumbuh ke 12 terbit dan 8 draf | [x] | Commit `f789219`; cukup untuk membuat `Load more` benar-benar muncul |
| Baris kisi datar `GridRow` dan `STATE_LABEL` | [x] | Commit `f789219`; tiga sumber tab memakai satu kisi |
| Kartu 4:5 penuh `MediaTile` | [x] | Commit `ddfd16a`; gambar `object-cover`, status sebagai chip di atas gambar, scrim token saat hover |
| Badge waktu dihapus dari kartu | [x] | Waktu hanya berulang di dialog detail; nama aksesibel kartu tetap menyebutnya |
| Chip tengah ikon platform dan handle akun | [x] | `GridRow.platform`; `platforms` dari `configs/platforms`; strip draf tidak mengirim platform sehingga hanya judul yang tampil |
| Aksi edit dan hapus pada kartu draf | [x] | Dua tombol bulat 40 px menggantikan chip tengah saat hover; `PencilSimpleIcon` dan `TrashIcon`; terukur kelompok tombol tepat di tengah (dx 0, dy 0) |
| Hapus draf lewat dialog konfirmasi | [x] | `Delete this draft?` dengan `Keep draft` dan `Delete draft`; terukur 8 → 7 kartu setelah konfirmasi |
| Edit draf membuka wizard terisi | [x] | `draftFromContent` di `lib/wizard.ts`, `?draft=<id>`, wizard langsung di tahap Detail; terukur judul `Five bus routes, one map` terisi |
| Edit dan hapus bertahan setelah API | [ ] | Sekarang hanya untuk kunjungan halaman: `removed` dan `sessionStorage`, tanpa endpoint |
| Badge carousel di kartu terbit dan draf | [x] | `CardsIcon` pojok kanan atas, `slideCount` dari `slideUrls`; terukur 24 px, opasitas 1 tanpa hover |
| Slide bergeser di atas track beranimasi | [x] | `SlideTrack`; `translateX(-index * 100%)`, transisi 300ms, slide berikutnya masuk dari tepi |
| Penghitung `1 / 3` diganti titik | [x] | `SlideDots` di dialog dan wizard; titik 8 px, aktif penuh, lainnya 60 persen; teks `Slide n of m` tetap untuk pembaca layar |
| Geser slide dengan scroll mendatar dan usap | [x] | `useSlideSwipe`; satu flick = satu slide, flick berikutnya langsung diterima (dorongan dari ekor: 4ms, setelah jeda 80ms: satu event), tanpa timer cooldown; wheel mendatar tidak menggeser halaman |
| Tabs primitif di seluruh sistem | [x] | Content, Accounts, Analytics, dan wizard Detail; tidak ada lagi `role='tab'` buatan sendiri |
| Kisi `ContentGrid` dan `DraftStrip` ditulis ulang | [x] | Commit `ddfd16a`; keduanya memakai `MediaTile` yang sama |
| Pita meta dua baris dan nama aksesibel kartu | [x] | Commit `c088232`, `2206cbe` |
| Bento publikasi digantikan kisi 4:5 | [x] | Commit `ddfd16a`; `PublicationBento` (kini `ContentGrid` sejak `f789219`) tidak ada lagi |
| Tab `All`, `Published`, dan `Drafts` | [x] | Commit `14f76ae`; `ContentTabs` dengan jumlah baris; trigger 47 px |
| Tab wizard Detail memakai primitif `Tabs` | [x] | Tombol dengan `role='tab'` diganti `TabsList`/`TabsTrigger`/`TabsContent`; trigger 47 px |
| Paginasi delapan kartu dan `Load more` | [x] | Commit `14f76ae`; `PAGE_SIZE = 8`, kembali ke halaman pertama saat tab berganti |
| Dialog detail konten | [x] | Commit `14f76ae`; `ContentDetailDialog`, panel `24rem`, chevron hanya untuk pos banyak slide |
| Kepala dialog menyebut lokasi akun | [x] | Menggantikan baris `Single Image · Manual`; fakta ketiga menjadi `Slides` |
| Halaman dan rute Publication dihapus | [x] | Commit `14f76ae`; `pages/publication.tsx`, `/simedia/publication`, dan entri navigasinya keluar |
| Halaman dan rute detail konten dihapus | [x] | Commit `14f76ae`; `pages/content-detail.tsx` dan `/simedia/content/{id}` keluar, begitu juga sisa direktori `publication/` |
| Cincin fokus chevron dialog dan akun draf | [x] | Commit `917a5d9`; chevron memakai `group-focus-visible`, draf mengambil akun dari target konten |
| Type check, lint, dan build | [x] | 73 test, 417 assertion, tsc, eslint, build lulus |
| Pencarian dan filter akun | [ ] | Tertunda; tab hanya membagi draf dan terbit |
| Aksi publish, schedule, cancel, dan reconcile | [ ] | Tertunda; belum ada backend |
| Keadaan memuat dan galat Content | [ ] | Tanpa backend tidak ada yang bisa memicunya |
| Audit ukuran 375, 768, 1280, dan 1440 | [ ] | Diperiksa 390, 640, 700, 767, dan 1440; 375, 768, dan 1280 belum |
| Audit modul Content | [ ] | Menunggu Product Owner |

### 4c. Progres Accounts

| Butir | Status | Bukti |
| --- | --- | --- |
| Tiga KPI akun | [x] | Merge `feat/modul-accounts`; Total, Connected, Disconnected |
| Tabel akun dengan baris sebagai pembuka | [x] | Merge `feat/modul-accounts`; `aria-label="View {handle} details"` |
| Tabel diringkas jadi Account, Location, dan Status | [x] | Belum di-commit; template dan platform pindah ke dialog detail, `table-fixed` dengan padding status |
| Dialog detail dengan tab Info dan Template | [x] | Merge `feat/modul-accounts`; tinggi panel sama di kedua tab |
| Preview template 1:1 dengan strip thumbnail | [x] | Merge `feat/modul-accounts`; nama desain, bukan nama rasio |
| Tab benar-benar bertumpuk di atas panel | [x] | Commit `ece27c1`; `data-horizontal` diganti `data-[orientation=horizontal]` dan dibawa ke `main` saat merge |
| Audit modul Accounts | [ ] | Menunggu Product Owner |

### 4d. Progres Analytics

| Butir | Status | Bukti |
| --- | --- | --- |
| Empat KPI likes, komentar, views, dan total pos | [x] | `AnalyticsKpiRow`; baris flex, tiap kartu `flex-1` |
| Grafik area dengan kontrol periode | [x] | `AnalyticsChart`; tiga rentang, `seriesForPeriod` memotong 90/30/7 hari |
| Grafik Views di kartu terpisah | [x] | `AnalyticsViewsChart`; sumbu sendiri karena views satu orde lebih besar |
| Grafik monokrom sesuai referensi | [x] | Seri Likes `--color-foreground`, Comments `--color-muted-foreground`, tanpa token chart |
| Kontrol periode tetap saat rentang berganti | [x] | Judul kiri, kontrol kanan `sm:w-72`, segmen berbagi `flex-1`; diukur di 1280 dan 390 |
| Pemilih akun menggerakkan KPI, grafik, dan kisi | [x] | `seriesForAccount` dan saringan `account_id` di halaman |
| Kisi pos terbit dengan views, suka, dan komentar saat hover | [x] | Angka di tengah gambar; pil status, waktu, dan handle dibuang khusus di Analytics |
| Scrim gelap saat hover dan chip ikon platform + akun | [x] | Token `--scrim`; terukur opasitas scrim 1 saat hover/fokus, 0 di sentuh; ikon 16 px, chip 153 px di kartu 279 px |
| Detail pos memuat views, likes, dan komentar | [x] | `ContentDetailDialog` menerima `stats` opsional, halaman Content tidak mengirimnya |
| Detail Analytics tanpa badge status dan tanpa riwayat versi | [x] | Badge hanya saat `!stats`; baris `Versions` diganti `Slides` di ketiga halaman |
| Grafik kosong saat tidak ada pos terbit | [x] | `SimediaEmptyState` menggantikan kisi, bukan grafik kosong |
| Metrik tidak tersedia ditandai, bukan nol | [ ] | PRD §11; data contoh memakai angka nyata, penandaan menunggu API |
| Audit modul Analytics | [ ] | Menunggu Product Owner |

### 4e. Progres Dashboard

| Butir | Status | Bukti |
| --- | --- | --- |
| Satu snapshot untuk seluruh halaman | [x] | `lib/dashboard.ts`; `dashboardSnapshot` membaca grid yang sama dengan Content |
| Strip perhatian hanya saat ada kegagalan | [x] | `DashboardAttentionStrip` mengembalikan `null` saat `count === 0`; terukur: tidak ada `role="alert"` di kedua lebar |
| Empat KPI | [x] | Terukur: `3 of 5`, `12`, `0`, `0` |
| Donut komposisi dengan total di tengah | [x] | Terukur: pusat `20`, legenda `Published 12`, `Draft 8` |
| Bar aktivitas empat belas hari | [x] | Terukur: domain 19 Okt–1 Nov, pitch 37 px, dua hari kosong tetap memegang slot |
| Daftar terbit terbaru membuka detail pos | [x] | Terukur: lima baris, dialog `Ratio`, `Updated`, `Versions` |
| Audit modul Dashboard | [ ] | Menunggu Product Owner |

## 5. Modul backend

| Modul | Status | Catatan |
| --- | --- | --- |
| Fondasi API | [x] | Autentikasi sesi, limiter, rute terlindungi; commit `5ef5bd3` |
| Content | [x] | Halaman membaca props; hapus, hapus massal, dan publish lewat `/api/v1` di `7ad5ad4` |
| Create | [x] | Draf disimpan lewat API; gambar hanya dari Cloudflare Workers AI di `e5b1532` |
| Accounts | [x] | Lima akun dari seeder; halaman akun membaca backend di `17d2dc1` |
| Publication | [x] | Jadwal dan percobaan terbit dikirim sebagai props; belum ada pengiriman ke Instagram |
| Analytics | [x] | `post_metrics` per pos per hari di `7bfe25c`; sumber metrik masih data contoh |
| Dashboard | [x] | Ringkasan dari satu snapshot kisi yang sama dengan Content di `41664d4` |

Rencana migrasi backend: `docs/superpowers/plans/2026-11-03-migrasi-backend-narvia-v1.md`, delapan task, selesai di `2490f0f`.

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
| Teks AI pada Create | Selesai: `useAiGeneration` memanggil job generasi dan menunggu status server |
| Provenance Instagram pada payload | `buildSavePayload` belum punya kolom sumber Instagram; atribusi baru dikirim untuk berita |
| Post Instagram pada pilih referensi | Masih contoh statis dari `configs/instagram-posts.ts`; belum membaca akun nyata |
| Keadaan gagal pada proses generate | Selesai: dialog menampilkan pesan provider dan tombol Try again |
| Gambar AI pada draf hasil generate | Selesai: batch Cloudflare menulis ke versi teks; butuh `CLOUDFLARE_ACCOUNT_ID` dan `CLOUDFLARE_AI_API_TOKEN` |
| Keadaan memuat dan galat Content | Tanpa backend tidak ada yang bisa memicunya; `ContentGrid`, `DraftStrip`, dan dialog menandai `shortcut:` di komentarnya |
| Pencarian dan filter akun Content | Belum ada; tab hanya membagi draf dan terbit |
| Aksi publish, schedule, cancel, dan reconcile | Belum ada; dialog detail hanya menampilkan fakta konten dan tautan `Open in Instagram` bila ada |
| Kolom prompt pada dialog detail | Sengaja tidak ada; teks ditulis di wizard Create |
| Pindah `components/simedia/publication/` ke `components/simedia/content/` | Selesai; `f789219` memindahkan `ContentGrid` dan `DraftStrip`, `14f76ae` menghapus sisa `ContentDetail.tsx` dan direktorinya. `mock/content.ts` dan `lib/content-grid.ts` menggantikan berkas lama |
| Jumlah rute pada `AGENTS.md` | `AGENTS.md` menyebut sembilan rute frontend. Rute halaman frontend yang direncanakan lalu terpasang ada lima (`home`, `content`, `content/create`, `accounts`, `analytics`); jumlah rute aplikasi seluruhnya juga sembilan, karena `php artisan route:list --except-vendor` menghitung `/`, `login` GET, `login` POST, dan `logout` POST. Angka di `AGENTS.md` kebetulan benar dengan alasan yang berbeda. `AGENTS.md` milik Product Owner dan tidak diubah |

## 6. Integrasi

| Butir | Status | Catatan |
| --- | --- | --- |
| Implementasi repository memakai API | [ ] | |
| Masuk dan sesi memakai API nyata | [ ] | |
| Content memakai API | [ ] | Termasuk baris publikasi dan status terbit |
| Create memakai API | [ ] | |
| Accounts memakai API | [ ] | |
| Analytics memakai API | [ ] | |
| Dashboard memakai API | [ ] | |
| Alur ujung ke ujung lulus | [ ] | |
| Arsip repo sumber | [ ] | |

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
| Rencana modul Publication | Selesai dijalankan; halaman Publication digantikan pustaka Content di `14f76ae` |
| Rencana modul Analytics | Selesai dijalankan; 5 task, modul prototipe di `main` |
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
| Metrik Analytics yang tidak tersedia | PRD §11 meminta penandaan, bukan angka nol; baru bisa dikerjakan saat API metrik ada |
| Sampel tanpa kegagalan aktif | Strip perhatian dan batang `--destructive` tidak terlihat dengan data contoh, karena satu-satunya publikasi `FAILED` sudah diperbaiki terbit berikutnya. Perlu sampel `FAILED` baru, yang juga mengubah halaman Content |
| Alat audit visual | Playwright sebagai devDependency; artefak `.impeccable` dan `.taste-skill` diabaikan git |
| Middleware `auth` | Terpasang; sempat dilepas sementara untuk review UI lalu dikembalikan |
| `.env` dan `.env.local` | Tidak boleh dibaca untuk dokumen, disalin, atau di-commit |
