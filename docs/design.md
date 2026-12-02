# Desain simedia

Dokumen ini menjelaskan prinsip tampilan, token, tipografi, komponen, ikon, pola halaman, dan aksesibilitas.

## 1. Prinsip

| Prinsip | Arti dalam tampilan |
| --- | --- |
| Tenang | Permukaan bersih, sedikit garis, warna aksen hanya untuk hal penting |
| Jelas | Satu halaman punya satu tujuan dan satu aksi utama |
| Konsisten | Komponen, jarak, radius, dan status berasal dari satu sumber |
| Jujur | Keadaan kosong, memuat, galat, dan terisi selalu ditampilkan apa adanya |
| Mudah dipindai | Peran tipografi tetap untuk judul, label, angka, dan status |
| Aksesibel | Fokus terlihat, label terbaca, ikon bernama, kontras cukup |

## 2. Bahasa

Antarmuka dwibahasa: Inggris (`en`, default) dan Indonesia (`id`). Tombol `ID / EN` di header, tepat di kiri `Search`, mengganti bahasa tanpa reload dan menyimpan pilihan di `localStorage` (`simedia.locale`). Atribut `<html lang>` ikut diperbarui. Pengecualian aturan bahasa Inggris ini disetujui Product Owner.

Yang diterjemahkan: judul dan deskripsi halaman, label navigasi, KPI, tab, filter, tombol, placeholder, pesan validasi dan galat, empty state, dialog, serta toast. Yang tidak diterjemahkan: nama merek dan produk (`simedia`, `Instagram`, `TikTok`, `YouTube`, `Facebook`, `Threads`, `WITA`), `@handle`, data konten pengguna, nama templat dari database, dan teks di dalam kanvas template yang sudah dikustomisasi.

| Contoh | Inggris (`en`) | Indonesia (`id`) |
| --- | --- | --- |
| Nama modul | Dashboard, Content, Create, Schedule, Batch, Accounts, Analytics, Sentiment | Dasbor, Konten, Buat, Jadwal, Batch, Akun, Analitik, Sentimen |
| Status konten | Draft, Published | Draf, Terbit |
| Status publikasi | Pending, Sending, Published, Failed, Unknown, Cancelled | Menunggu, Mengirim, Terbit, Gagal, Tidak diketahui, Dibatalkan |
| Tombol utama | Save draft, Schedule, Publish now, Retry | Simpan draf, Jadwalkan, Terbitkan sekarang, Coba lagi |
| Pesan galat | We could not save this draft. Check your connection and try again. | Draf tidak dapat disimpan. Periksa koneksi lalu coba lagi. |

Teks Inggris tetap menjadi kunci kamus di `resources/js/lib/i18n/id.ts`, sehingga teks asli tetap terbaca di JSX dan test backend yang membaca string literal tetap lulus.

## 3. Token warna

Nilai diambil dari `resources/css/app.css` dan dinyatakan dalam format oklch.

| Token | Terang | Gelap |
| --- | --- | --- |
| background | 0.985 0 0 | 0.145 0 0 |
| foreground | 0.145 0 0 | 0.985 0 0 |
| card | 1 0 0 | 0.205 0 0 |
| popover | 1 0 0 | 0.205 0 0 |
| primary | 0.205 0 0 | 0.922 0 0 |
| primary-foreground | 0.985 0 0 | 0.205 0 0 |
| brand | 0.61 0.134 161 | 0.75 0.15 161 |
| brand-foreground | 0.205 0 0 | 0.175 0.03 161 |
| brand-soft | 0.96 0.03 161 | 0.27 0.04 161 |
| secondary | 0.97 0 0 | 0.269 0 0 |
| muted | 0.97 0 0 | 0.269 0 0 |
| muted-foreground | 0.556 0 0 | 0.708 0 0 |
| accent | 0.97 0 0 | 0.269 0 0 |
| destructive | 0.577 0.245 27.325 | 0.704 0.191 22.216 |
| border | 0.922 0 0 | putih 10 persen |
| input | 0.922 0 0 | putih 15 persen |
| ring | 0.708 0 0 | 0.556 0 0 |
| scrim | hitam 55 persen | hitam 55 persen |
| sidebar | sama dengan background | sama dengan background |

Token grafik `chart-1` sampai `chart-5` punya nilai terpisah untuk terang dan gelap.

Aturan pemakaian:

| Aturan | Ketentuan |
| --- | --- |
| Warna semantik | Wajib lewat token, bukan warna langsung |
| Brand | Hanya untuk tanda merek dan sorotan |
| Destructive | Hanya untuk galat dan hapus |
| Status | Memakai pasangan latar dan teks yang kontras |
| Larangan | Tidak boleh memakai `text-white` atau `bg-black` langsung |
| Hijau dan kuning | Warna emerald dan amber hanya di lencana status, tidak di tombol, latar halaman, atau grafik |
| Kolom isian | Semua kolom teks memakai latar `muted` di terang dan gelap; bukan latar transparan |

## 4. Tipografi

Arah tipografi: Editorial Newsroom. Serif hanya untuk judul halaman dan judul bagian; isi, label, kontrol, dan tabel tetap sans supaya cepat dipindai. Kanvas template memakai Archivo.

| Peran | Huruf | Kelas | Gaya |
| --- | --- | --- | --- |
| Judul halaman | Newsreader | font-heading | 2xl sampai 1.75rem, serif, berat 500 |
| Judul bagian | Newsreader | font-heading | lg, serif, berat 500 |
| Judul kartu | Inter | font-sans | base, medium |
| Judul modal | Newsreader | font-heading | xl, serif, berat 500, leading-7 |
| Isi | Inter | font-sans | sm, leading-6 |
| Label | Inter | font-sans | sm, medium |
| Teks bantu | Inter | font-sans | sm, muted-foreground |
| Metadata | Inter | font-sans | xs, muted-foreground |
| Angka dan statistik | JetBrains Mono | font-mono | tabular-nums |
| Kanvas template | Archivo | font-template | hanya di kanvas 1080 piksel |

Aturan:

- Sokoguru hierarki adalah ukuran, berat, dan jarak. Huruf serif bukan satu-satunya penanda judul.
- Serif tidak dipakai untuk tombol, label formulir, tabel, lencana, angka, atau teks isi.
- Judul kartu memakai Inter karena kartu berada di dalam daftar yang dipindai cepat.
- Satu `h1` per halaman lewat `SimediaPageHeader`.
- Judul modal memakai satu perlakuan tetap di `DialogTitle`; jangan menimpanya per dialog.
- Judul layar wizard memakai Inter `text-base leading-5 font-semibold`, bukan serif.
- Deskripsi maksimal dua baris.
- Tidak ada huruf kapital semua kecuali label kecil yang memang dirancang.
- Tidak ada huruf di luar empat huruf di atas.
- Angka penting memakai `tabular-nums`.
- Keempat huruf dimuat lewat Vite sebagai font variabel dengan fallback metrik yang setara. Berkas huruf disimpan di repo, bukan diambil dari layanan luar saat halaman dibuka.
- Perubahan huruf kanvas template mengubah gambar keluaran Instagram, sehingga setiap template harus diperiksa ulang di lebar 1080 piksel.

## 5. Radius dan jarak

| Token | Nilai |
| --- | --- |
| sm | 0.375rem |
| md | 0.5rem |
| lg | 0.625rem |
| xl | 0.875rem |
| 2xl | 1.125rem |
| 3xl | 1.375rem |
| 4xl | 1.625rem |

| Keperluan | Jarak |
| --- | --- |
| Ikon dengan teks | gap-1 atau gap-2 |
| Isi bagian dan daftar kartu | gap-3 |
| Kelompok kecil | gap-4 |
| Antar bagian halaman | gap-6 |
| Kartu ringkas | p-4 |
| Kartu dan dialog | p-6 |
| Tepi halaman | px-4 di layar kecil, px-6 di layar besar |

Jarak antar bagian harus lebih besar daripada jarak di dalam bagian. Skala Tailwind saja; tidak ada nilai piksel acak.

## 6. Shell dan navigasi

| Hal | Ketentuan |
| --- | --- |
| Sidebar desktop | Sepuluh tujuan berlabel sesuai bahasa aktif (`en` atau `id`) |
| Keadaan diam | Rel ikon yang menyatu dengan latar halaman |
| Saat kursor masuk | Rel melebar sebagai lapisan di atas konten, dengan latar dan bayangan sendiri |
| Penanda aktif | Ikon tujuan aktif memakai berat fill; latar baris tidak diwarnai |
| Ikon Create | Tanda `+`, jadi penanda aktifnya berat `bold`; `+` tidak punya bentuk fill. Halaman Create dirender di luar shell, jadi berat `bold` menyala selama menu platform terbuka |
| Konten | Tidak boleh bergeser saat sidebar melebar |
| Menu Create | Menempel di dalam rail: rail melebar dan tetap melebar selama menu terbuka, lalu kembali ke ikon saat menu ditutup |
| Klik di luar | Menutup menu Create dan mengembalikan rail ke ikon dalam satu klik; tidak ada lapisan penutup yang menutupi rail |
| Navigasi bawah | Di bawah 768 piksel; empat tujuan tanpa Create, tanpa menu More |
| Create di ponsel | Tombol `+` di ujung kiri header, karena bottom nav hanya memuat empat tujuan |
| Palet perintah | Hanya memuat tujuan yang ada |
| Rute aktif | Rute persis menang atas awalan; wizard tetap menandai Content |
| Remah roti | Tidak dipakai |
| Tombol tema | Di header; pilihan diingat dan diterapkan sebelum tampilan pertama |
| Judul halaman | Lewat `SimediaPageHeader` berisi judul, deskripsi, dan aksi |

Urutan tujuan: Dashboard, Content, Create, Schedule, Batch, Accounts, Analytics, Sentiment. Create tetap menjadi tujuan di sidebar dan membuka menu platform. Di ponsel, Create pindah ke ujung kiri header dan bottom nav memuat lima tujuan: Dashboard, Content, Schedule, Batch, Accounts; Analytics dan Sentiment dibuka dari sheet menu.

Menu platform dirender di dalam rail, bukan sebagai kartu mengambang: panelnya turun tepat di bawah baris Create, rata kiri dengan baris itu, dan label tujuan ikut terbuka selama menu aktif karena daftar platform adalah konteks untuk memilih. Popover Base UI tetap memakai `Portal`, tetapi `container` diarahkan ke rail itu sendiri sehingga panel masuk ke dalam sidebar. Karena `open` dimiliki sidebar, klik di luar yang ditangani popover sekaligus mengembalikan rail ke ikon — itu sebabnya tidak ada overlay: overlay yang cukup lebar untuk menangkap semua klik di luar akan menutupi rail dan memblokir tujuannya.

## 7. Daftar platform

| Platform | Tampilan | Bisa dipilih untuk terbit |
| --- | --- | --- |
| Instagram | Ikon dan label | Ya, bila akun terhubung |
| TikTok | Ikon dan label Read only | Tidak |
| X | Ikon dan label Read only | Tidak |
| Threads | Ikon dan label Read only | Tidak |
| Facebook | Ikon dan label Read only | Tidak |

Satu daftar konfigurasi menjadi sumber label, ikon, dan status platform. Label Read only harus berupa teks, bukan hanya warna.

## 8. Komponen

| Kelompok | Komponen |
| --- | --- |
| Tombol | default, secondary, outline, ghost, destructive |
| Formulir | input, textarea, label, select, switch, input-group |
| Umpan balik | alert, sonner, skeleton |
| Lapisan | dialog, sheet, dropdown-menu, tooltip |
| Navigasi | sidebar, tabs, command |
| Tampilan | card, badge, separator, skeleton |
| Data | chart dengan recharts |
| Komposisi simedia | SimediaPageHeader, SimediaSection, SimediaEmptyState, SimediaErrorBanner, SimediaBadgeRow |
| Wizard | CreateWizard, WizardStepNav, WizardTopBar, WizardValidationNotice, MediaStep, MediaCropScreen, MediaUpload, DetailStep, PublicationStep, TemplateSlide |
| Create | CreateSetupDialog, CreateModeDialog, CreateAccountDialog, CreatePickDialog, AiProcessView |
| Content | ContentFilters, ContentPreview, MediaTile, DraftStrip, ContentGrid, ContentTabs, ContentDetailDialog |
| Schedule | ScheduleCalendar, ScheduleCard, ScheduleAddDialog |
| Sentiment | SentimentSearchBar, SentimentReferenceCard, SentimentDetailDialog, GenerationDialog |
| Templates | TemplateBuilderDialog, TemplateManualWorkspace, TemplateLayerPalette, TemplateLayerList, TemplateLayerInspector, TemplateLayerCanvas |
| Login | BackgroundPaths |
| Accounts | AccountDetailDialog, AccountSetupWizard, AccountLocationStep, AccountTemplateStep, AccountTemplateCarousel |
| Analytics | AnalyticsKpiRow, AnalyticsChart |
| Dashboard | DashboardAttentionStrip, DashboardKpiRow, ContentCompositionChart, PublishingActivityChart, RecentPublications |

Aturan komponen:

- Semua primitif berasal dari `resources/js/components/ui`.
- Tidak ada logika domain di primitif.
- Varian lewat `cva`, bukan kelas kondisional berserak.
- Setiap komponen data punya keadaan kosong, memuat, galat, dan terisi.
- Komposisi khusus simedia berada di `resources/js/components/simedia`, bukan di `ui`.
- Primitif baru di luar shadcn memerlukan persetujuan Product Owner.

## 9. Ikon

| Aturan | Ketentuan |
| --- | --- |
| Sumber | Hanya Phosphor lewat `@phosphor-icons/react` |
| Ukuran | size-4 untuk umum, size-5 untuk navigasi |
| Berat | regular saat diam, fill saat aktif |
| Tombol ikon | Wajib punya `aria-label` atau tooltip |
| Ikon status | Selalu berpasangan dengan teks |
| Larangan | Tidak ada SVG merek buatan sendiri |

## 10. Pola halaman

| Halaman | Susunan | Aksi utama |
| --- | --- | --- |
| Login | Latar `BackgroundPaths` penuh viewport, wordmark SIMEDIA, satu kartu Sign in 25rem | Masuk ke aplikasi |
| Dashboard | Kepala halaman, kartu ringkasan, grafik komposisi konten, grafik aktivitas empat belas hari, daftar terbit terbaru | Membuka Create |
| Content | Kepala halaman, baris filter, tab All/Published/Drafts, strip draf atau kisi 4:5, paginasi | Membuka detail; publikasi dimulai dari Create |
| Create | Kepala halaman, dialog setup satu pertanyaan per layar, wizard tiga langkah, panel isi, ringkasan | Menyimpan draft, menerbitkan, atau menjadwalkan |
| Schedule | Kepala halaman, `Add drafts`, toolbar kalender dengan tiga tampilan, kalender minggu/bulan/daftar | Menempatkan draf pada hari dan menulis jamnya |
| Accounts | Kepala halaman, tiga KPI, tabel tiga kolom (Account, Location, Status), dialog detail dua kolom | Membuka detail akun |
| Analytics | Kepala halaman, baris filter yang sama dengan Content, empat KPI, satu grafik gabungan, kisi pos, detail pos | Menyaring akun, platform, dan rentang |
| Sentiment | Kepala halaman, panel pencarian keyword, satu grid References berisi post dan artikel, ringkasan kelas, dialog detail pembuatan konten | Mencari keyword, mencari artikel sumber, membuat Content Contra atau Pro dengan AI |

Aturan pola:

- Skeleton navigasi mengikuti modul tujuan: Schedule memakai toolbar + tujuh kolom, Sentiment memakai panel cari + grid referensi, Batch memakai panel referensi + accounts. Modul yang tidak dikenal memakai skeleton Dashboard.
- Filter berada di atas daftar dan tidak hilang saat daftar kosong.
- Kartu dan baris konsisten antar modul.
- Paginasi tampil bila halaman lebih dari satu.
- Detail tampil di dialog atau halaman, tidak pernah dialog bertumpuk. Proses AI pada Create memakai pengganti isi dialog, bukan dialog kedua.
- Aksi merusak memakai dialog konfirmasi dan tombol destructive.
- Hasil aksi memakai Sonner, bukan alert halaman.
- Keadaan kosong menjelaskan sebab dan tindakan berikutnya.

### Alur Dashboard

Dashboard menjawab apa yang perlu diurus hari ini, bukan bagaimana performanya; views, suka, dan komentar tinggal di Analytics dan tidak diulang di sini.

Strip perhatian hanya dirender bila ada publikasi yang publikasi perwakilannya `FAILED`. Hari tenang tidak menampilkan kartu "All clear", jadi baris KPI naik dan halaman lebih ringkas. Akun yang terputus tidak masuk strip; ia hanya terbaca di kartu Connected yang menampilkan rasio `3 of 5`. Strip tidak punya tautan, karena halaman Content belum punya filter status dan tautan seperti itu akan mendarat di kisi tanpa filter.

Komposisi konten memakai donat monokrom dengan total di tengah dan legenda dua baris. Aktivitas publikasi memakai batang empat belas hari; hari tanpa terbit tetap memegang slotnya, dan hari yang punya kegagalan memakai `--destructive`. Keduanya menampilkan keadaan kosong, bukan grafik kosong.

Baris daftar terbit terbaru adalah tombol yang membuka dialog detail pos yang sama dengan modul Content, tanpa angka metrik.

### Alur Accounts

Tabel akun memuat tiga kolom saja: `Account`, `Location`, dan `Status`. Template dan platform pindah ke dialog detail, karena keduanya fakta yang dibaca setelah akun dipilih, bukan pembanding antar baris.

- Baris adalah tombol pembuka dialog: `role="button"`, `tabIndex={0}`, `aria-label="View {handle} details"`, dan Enter atau Space membukanya. Tidak ada tombol panah. Pada layar `< sm`, tabel beralih menjadi daftar kartu vertikal bertumpuk (`min-h-16`) tanpa scroll horizontal.
- Tabel memakai `table-fixed`, sebab handle memakai `truncate`; tanpa itu lebar kolom mengikuti nama terpanjang. Kolom `Account` mengambil sisa lebar, `Location` `w-32`, dan `Status` `w-32` (`sm:w-36`) supaya kata `Disconnected` beserta padding-nya muat sampai lebar ponsel.
- Sel memakai padding `px-3` (`sm:px-4`) di semua kolom, termasuk `Status`, sehingga teks status tidak pernah menempel garis tabel.
- `Location` juga memakai `truncate`: nama lokasi panjang memotong dirinya sendiri, bukan mendorong kolom lain.
- Dialog detail akun adalah kartu balik yang sama dengan dialog detail konten: panel `Dialog` transparan dan kartu satu-satunya permukaan. Sisi depan menampilkan carousel template `4/5` dengan footer avatar dan handle; sisi belakang memuat handle, lokasi, status, nama dan deskripsi template, fakta akun, serta tombol aksi di kaki: `Verify connection` + `Disconnect` saat terhubung, dan `Connect again` + `Delete account` (dengan dialog konfirmasi hapus akun & sesi Composio) saat terputus. Menekan di mana pun pada kartu membaliknya; panah carousel dan tombol aksi mempertahankan kliknya. Kartu diam, berputar 500ms, dan menghormati `prefers-reduced-motion`.
- Navigasi mobile (`< md`) memakai `BottomNav` 5-slot (4 tujuan utama: `Dashboard`, `Content`, `Schedule`, `Accounts` + tombol `More` yang membuka bottom sheet untuk `Batch`, `Analytics`, `Sentiment`, `Templates`, `Logs`). Seluruh kontrol sentuh mobile memakai token `--touch-target-min: 2.75rem` (`44×44px`).
- Bingkai preview selalu `4/5`: template adalah sistem desain, bukan rasio, sehingga template yang sama digambar pada rasio apa pun yang dipilih draf. Karena itu mengubah template tidak pernah mengubah bentuk bingkai, dan semua akun dibaca pada satu bentuk yang sama. Dots duduk di tengah bawah, di posisi yang sama dengan dialog detail konten, supaya posisi slide selalu dibaca di tempat yang sama di seluruh aplikasi.
- Koneksi yang belum ACTIVE menjawab 409. Halaman mengulang referensi yang sama setelah 1, 2, dan 4 detik sebelum menyerah; sesi server bertahan sampai identitas tersimpan, dan kegagalan akhir memuat ulang props supaya baris yang sudah dibuat penyedia tidak tersembunyi.

### Alur Create

Create dibuka sebagai satu dialog setup di atas halaman yang sedang aktif — Dashboard, Content, Schedule, Accounts, atau Analytics — lalu proses AI bila dipilih, lalu wizard. `CreateProvider` di `AppLayout` yang memiliki state modal; overlay dialog menutup seluruh halaman, dan query `?create=1` (plus `&draft=<id>`) menyimpan state agar Back dan refresh bekerja. Layarnya berganti di tempat; dialognya tidak bertumpuk.

| Urutan | Tahap | Lebar | Isi |
| --- | --- | --- | --- |
| 1 | Account | 510px, tinggi 540px (desktop) | Daftar akun Instagram: handle, provinsi, status; cek di baris terpilih; daftar menggulir bila akun bertambah |
| 2 | How | 510px | Dua baris mode: Manual dan Generate with AI |
| 3 | Reference | 1024px | Tabs `Articles`/`Instagram`, grid referensi, dan input `Slides` (1–5) dalam satu layar; hanya pada jalur Generate with AI |

| 5 | Generate with AI | 770px | Lima tahap berurutan dengan bar progres datar, menggantikan isi setup, lalu wizard terbuka |
| 6 | CreateWizard | 510px dan 770px | Media, Detail, Publication; lebar mengikuti tahap |

Aturan alur Create:

- Ketiga pertanyaan setup berbagi satu cangkang `CreateSetupDialog`: judul `text-2xl` serif, deskripsi `text-sm`, baris dengan garis bawah, fokus `ring-2 ring-ring` di dalam baris.
- Langkah Account memakai tinggi tetap 540px di desktop; daftar akun menggulir di dalam `ScrollArea` dengan gutter kanan `pr-3` agar scrollbar tidak menimpa baris, sementara judul dan footer tetap. Di ponsel tinggi tetap itu tidak dipakai. Baris akun menampilkan handle sebagai judul, lalu provinsi dan status di bawahnya — username tidak diulang; akun tanpa lokasi menulis `No location set`.
- Indikator langkah pada setup adalah milik wizard (`flowSteps`, `flowSetupCount`), sehingga setup dan wizard terbaca sebagai satu perjalanan, bukan dua stepper. Sebelum mode dipilih, indikator menampilkan jalur terpanjang; memilih Manual menghapus terlihat dua pertanyaan yang tidak akan ditanyakan.
- `Next` baru aktif setelah pertanyaan di layar itu dijawab. `Prev` tidak tampil di layar pertama, dan tombol tutup selalu ada; keduanya satu-satunya jalan keluar bersama Escape.
- Aplikasi ponsel memakai header setinggi `h-14` berisi nama langkah, `Prev`, tutup, dan `Next`/`Start`, ditambah bilah progres tipis; desktop memakai header judul-deskripsi dan footer. Layar ponsel adalah kartu ringkas, kecuali langkah Reference yang memakai layar penuh karena kisi dua kolomnya memang memenuhi layar.
- Langkah Reference memakai 1024px (`w-[64rem]`) agar seragam dengan tahap Detail/Publication, dengan tinggi tetap 40rem; header, bar tabs 56px, bar scope 44px, dan footer tidak bergeser saat tab berganti. Angka tab Articles mengikuti jumlah artikel pada scope aktif; radio Nasional/Lokal memfilter grid dan angka bersama-sama. Grid 2 kolom di ponsel dan 4 kolom di desktop digulir oleh komponen `ScrollArea`; tab Instagram menampilkan `Follows account province · <province>` di baris scope.
- Baris header Reference juga memuat pemilih `Image style` di kiri input `Slides`: tombol yang menyebut gaya aktif beserta swatch keluarganya, membuka popover berisi 16 kartu dalam empat keluarga (Photographic, Cinematic, Illustrated, Stylised). Swatch memakai token `--chart-*` per keluarga, bukan gambar contoh: tidak ada aset yang menua saat prompt berubah. Pilihan ini menjadi `image_style` draf dan gaya awal setiap batch gambar.
- Tab Text di langkah Detail memuat baris `Image style` di atas `Use template`, dengan kalimat `Applies to the next image you generate. Slides that already have a picture keep it.` Tab Media memuat blok `Draw this slide` dengan pemilih gaya yang sama dan satu tombol `Generate` yang berubah menjadi `Drawing…`; aksi ini hanya menggambar slide aktif dan menandai `replace`, sehingga foto lama hanya ditimpa ketika diminta.
- Kartu referensi memakai cover 4:3 di atas dan badan `bg-card` di bawah: judul dua baris, sumber/waktu, dan status kualitas. Tidak ada scrim atau teks putih di atas foto, sehingga label tetap terbaca.
- Kartu terpilih ditandai ring primary inset dan cek di pojok kanan cover; tombol external link duduk terpisah di kiri atas.
- Video diperiksa durasinya lewat elemen metadata tersembunyi sebelum player dirender; video >20 menit hanya menampilkan alert, tanpa elemen `<video>` dan tanpa layar hitam. Video yang diunggah menjadi Reels: satu video, tidak ada carousel, dan template menggambar satu cover 9:16 dari frame pertama. Media step menampilkan pemutar video, bukan crop foto.
- Kartu referensi berbentuk kartu feed: gambar `4:3` di atas, judul maksimal tiga baris, lalu waktu relatif dan nama sumber di kaki. Tiga baris judul selalu dicadangkan dan kaki kartu memakai `mt-auto`, sehingga waktu dan nama sumber sejajar di semua kartu.
- Panel gallery menempel kanan dan lebarnya mengikuti jumlah media (`w-fit`), bukan selebar kanvas.
- Tiga kontrol media (crop, zoom, gallery) memakai satu warna saat tidak ada panel aktif; panel yang terbuka membuat kontrolnya putih dan dua lainnya pudar.
- Menu rasio crop memakai highlight baris biasa tanpa animasi dan langsung tertutup setelah memilih. Bingkai crop menganimasikan lebar dan tingginya selama 320ms saat rasio berubah; `prefers-reduced-motion` menggantinya seketika.
- Kartu artikel dan post punya tombol ikon external link di kiri atas. Tombol membuka halaman penerbit atau post Instagram di tab baru tanpa ikut memilih kartu; ikon memakai surface aplikasi agar tetap terbaca di atas foto.
- Semua panah carousel memakai `CarouselArrow`: lingkaran `bg-foreground` dengan caret `text-background` dan `weight='bold'`. Varian `overlay` memberi area klik setinggi gambar; varian `compact` memakai lingkaran 36px di strip dan canvas. Tidak ada panah caret telanjang atau lingkaran dengan warna berbeda.
- Kartu post memakai `preview_urls` (`/storage/...`) agar gambar tetap tampil saat host media publik mati. Verdict classifier tampil sebagai satu baris status di atas judul: lingkaran 16px berisi ikon cek dengan warna `brand` untuk `Good reference`, atau ikon peringatan dengan warna `destructive` untuk `Not recommended`. Tidak ada pill mengambang, tidak ada garis tepi berwarna, dan baris lama tanpa verdict tidak diberi penanda. Peringatan server tampil netral dengan `InfoIcon`; hanya kegagalan permintaan yang memakai warna `destructive`. Bila refresh lokal tidak menemukan URL baru, server mengirim warning `no new local articles` dan picker menampilkannya sebagai notice netral, bukan galat. Edisi lokal hanya memuat artikel tiga hari terakhir; refresh mempertahankan yang terbaru dan mengganti yang paling lama, tetap sepuluh bila tersedia.
- Baris `Start from scratch` selalu ada agar jalur Generate with AI tidak terjebak bila tidak ada referensi yang dipilih; menekannya langsung menyelesaikan setup.
- `Cover title`, `Point title`, `Opening text`, `Explanation`, `Conclusion title`, dan `Closing text` punya aksi `Hook` dan `Shorten` di label. Hook adalah kalimat pemancing yang tetap memakai fakta teks, bukan clickbait palsu; Shorten mempertahankan fakta. Keduanya memakai hook UI yang sama, menampilkan loading, dan menyediakan Undo. Caption dan category tidak punya aksi ini.
- Tombol `Refresh` di kaki dialog pemilih meminta server mengambil data baru — artikel lewat `POST /api/v1/news/refresh`, post lewat `POST /api/v1/instagram-posts/refresh` dengan `force: true` dan `location` provinsi akun yang dipilih — lalu memuat ulang props, tanpa menutup dialog: operator sedang memilih, dan menutupnya membuang referensi yang hampir dipilih. Satu tekan hanya memproses satu provinsi, bukan semua provinsi akun. Tanpa `force`, server menjawab dari baris post yang kurang dari 6 jam dengan peringatan dan tidak membayar pencarian Apify; membuka langkah atau memilih tidak membelanjakan apa pun. Selama berjalan ikon berputar dan tombol nonaktif; kegagalan permintaan tampil sebagai baris `role="alert"`, sedangkan peringatan server tampil netral sebagai `role="status"` dengan `InfoIcon`.
- Cakupan nasional/lokal berada di tab Articles pada langkah Reference. Berpindah ke tab Instagram tidak mengubah cakupan artikel; kembali ke Articles mempertahankan Nasional/Lokal yang dipilih.
- Saat cakupan `Local`, toolbar pemilih menyebut `Local edition · <province>` dengan ikon pin di samping radio; cakupan `National` tidak menampilkan lokasi. Akun tanpa provinsi menampilkan `No province set` dan empty state setup yang sudah ada.
- Draf yang terisi dari referensi langsung membuka tahap Detail.
- Publication memakai `slidesFor(total, draft.slides)` sebelum merender tab dan `SlideTrack`; slide yang belum punya baris tetap mendapat canvas fallback. `SlideTrack` tidak lagi memakai `overflow-hidden` sendiri: parent viewport yang memotong, jadi slide kedua dan seterusnya tidak terpotong oleh kotak selebar satu slide.
- Media memakai layar crop yang sama untuk semua media dengan pilihan 1:1, 4:5, 16:9, dan 9:16; 1:1 adalah default, 9:16 hanya untuk Reels, dan pilihan lain menampilkan peringatan crop untuk Reels. Video lebih dari 20 menit diblokir oleh alert di canvas yang memakai tata letak layar kosong; peringatan rasio dan kesalahan media lain memakai toast. Setiap slide di SlideTrack dikunci selebar frame dan dipotong agar slide tetangga tidak terlihat. Drag hanya menggeser posisi media di dalam frame—zoom tetap milik slider—sehingga video memakai overflow rasio aslinya dan tidak menampilkan area kosong. Di Detail, slide video menampilkan tombol play/pause hanya pada glyph di tengah; klik kanvas di luar glyph tidak memutar video. Slide video menampilkan tab `Crop` lebih dulu, lalu `Text` dan `Caption`: cover dipilih dari filmstrip lima frame yang bisa digeser dengan pointer atau keyboard, timeline filmstrip setinggi 80px punya dua handle dan area tengah yang bisa digeser untuk memindahkan seluruh clip, playhead berjalan saat handle digeser, dan switch original audio tersedia. Canvas Detail memakai rasio dan framing yang sama dengan Media; hanya slide aktif yang dirender agar slide tetangga tidak bocor ke tepi, dan video dirender di belakang template sehingga copy Text langsung terlihat sebagai overlay, tanpa FFmpeg saat mengedit. Sumber maksimal 20 menit; batas output 3 detik serta 60 detik untuk carousel video atau 900 detik untuk Reels. Encoding FFmpeg untuk hasil publikasi belum aktif.
- `Prev` dari Media membuka kembali pertanyaan setup terakhir: Reference pada jalur AI, How pada jalur manual. `Prev` dari Reference kembali ke How. Pada draf yang sedang diedit tanpa jawaban setup, `Prev` dari Media kembali ke Account.
- `Manual` melewati langkah Reference sepenuhnya.
- Panah kiri di tahap Media meninggalkan wizard dan kembali ke tahap setup; bila draf sudah berubah, muncul dialog konfirmasi yang sama dengan tombol tutup.
- `Next` di tahap Media tidak berjalan tanpa media; notice menyebut `Add a photo or video` dan kotak unggah mendapat fokus.
- Empty state Media menampilkan tanda foto dan kotak play yang saling menumpuk; keduanya stroke `text-muted-foreground` dengan ketebalan selaras: foto memakai weight `light`, kotak play memakai border `3px`, ikon play `bold`, dan offset `-right-4 -bottom-4` agar sudut foto tetap terlihat, tanpa fill ikon, dan latar `bg-muted` agar garis foto di belakangnya tertutup. Keduanya dekoratif; teks `Drop a photo or video here` tetap satu-satunya instruksi.
- `Cover title`, `Opening text`, dan `Hashtags` wajib pada Single Image maupun Carousel, karena kanvas menggambar ketiganya di kedua format. Notice harus menyebut kolom yang kosong sebelum cabang format, bukan setelahnya.
- Langkah Publication menutup kolom fakta dengan switch `Schedule content`, dan switch itu memilih satu aksi terminal per keadaan. Saat tertutup muncul tombol `Publish now`; saat terbuka muncul kolom `Date` dan `Time` tanpa tombol. Kolomnya dirender bersyarat, bukan disembunyikan, sehingga tab tidak pernah berhenti di kolom yang tidak terlihat.
- Switch yang sama mengganti aksi tombol di bilah atas: `Save draft` menjadi `Schedule`. Bilah atas merender aksi bernama apa pun sebagai teks, dan aksi generik `Next` tetap berupa panah. Tiga aksi memanggil `onSave` dengan `submission.action` berisi `draft`, `schedule`, atau `publish`.
- `Publish now` tidak boleh tampil bersama `Schedule`: dua tombol terminal dalam satu layar saling bertentangan dan terbit ke Instagram sulit ditarik. `Schedule` mati sampai `Date` dan `Time` terisi, dan `Date` memakai `min` hari ini sehingga jadwal tidak bisa jatuh ke masa lalu. `Publish now` menyimpan draf lalu memanggil `POST /api/v1/contents/publish` untuk draf itu, sehingga tidak perlu menekan `Schedule` lebih dulu; `Schedule` menyimpan draf lalu memanggil `POST /api/v1/contents/{id}/schedule` dengan waktu UTC.
- Save draft, Schedule, dan Publish now memakai kontrak readiness yang sama untuk semua template. Category dan opening bersifat opsional; Editorial Card tetap menampilkannya read-only, tetapi tidak punya jalur save khusus. Setelah aksi selesai, Create kembali ke Content tab `All`, bukan `Drafts`.
- Save draft selalu berakhir dengan `rendered_media_urls`; render dipakai ulang jika fingerprint input masih sama. Schedule dan Publish now memakai render itu tanpa menggambar ulang; jika render gagal, aksi dihentikan sebelum save.
- Kolom fakta Publication bergulir dengan scrollbar tersembunyi; dengan jadwal terbuka isinya lebih tinggi dari panel, dan tombol `Publish now` serta catatan penutup tetap terjangkau lewat gulir.
- Jumlah slide diisi di baris AI pada langkah How, bukan di dalam wizard. Nilai di atas lima dikoreksi saat diketik, sehingga kolom tidak pernah menampilkan angka yang tidak bisa ditampung draf.
- Input Slides berada di toolbar kanan langkah Reference, sejajar horizontal dengan tabs dan Refresh; nilainya dibatasi 1–5 tanpa teks bantuan.
- Strip kartu referensi menaruh gutter `md:px-5` di pembungkus, bukan di `ul` yang ikut tergulir, dan `md:scroll-pl-5` mengembalikan snap serta fokus kartu ke dalam gutter. Mask memakai gerbang opak 32px lalu ramp 64px, sehingga gutter 16–20px selalu di area opak dan pergeseran satu piksel tidak menembus fade.
- Tahap Generate with AI memakai bar progres datar tanpa gradien; tahap yang berjalan ditandai lingkaran berputar dan kata `In progress`, yang selesai ditandai cek dan `Done`. Tampilannya `AiProcessView` di dalam dialog yang sama, bukan dialog kedua di atasnya.
- Copy AI memakai Google AI Studio. Setiap slide mendapat fokus berbeda; headline/body tidak boleh berulang, caption tidak menyalin kalimat slide, dan hashtag harus unik. Pelanggaran diperbaiki sekali, lalu generation gagal jika masih berulang.
- Hasil generate mendarat di tahap Media supaya gambar yang dihasilkan terlihat pertama, baru Detail dengan teks yang sudah terisi.
- Gambar AI mengikuti judul dan copy slide. Cover memakai foto sumber. Slide 2 dan seterusnya memakai FLUX.1 schnell text-to-image tanpa reference; wajah orang boleh terlihat tetapi setiap orang anonim, berbeda, dan tidak menyerupai tokoh publik atau orang di cover. Tidak ada scene press-conference tetap. Overlay template tetap menggambar nama dan copy asli.
- Semua dialog Create memasang `disablePointerDismissal`: klik di luar dialog tidak menutupnya. Hanya tombol tutup, `Prev`, atau Escape yang menutup, supaya klik nyasar tidak membuang draf yang sudah diisi.

### Alur Content

Content menggabungkan draf dan pos terbit dalam satu halaman. Tidak ada halaman Publication lagi, dan detail konten berada di dialog, bukan di halaman sendiri.

| Bagian | Ketentuan |
| --- | --- |
| Tab | Tiga tab `All`, `Published`, dan `Drafts` dengan jumlah baris di sebelah label |
| Strip draf | Hanya di tab `All`; satu baris bergulir horizontal, kartu 212px; mask memudar di sisi yang masih punya kartu dan panah chevron muncul selama strip bisa digulir, `snap-x snap-mandatory`, scrollbar tersembunyi |
| Kisi | Kartu 4:5 penuh; gambarnya adalah post-nya sendiri — template konten dengan judul, kategori, dan handle di atas fotonya; dua kolom di layar kecil, empat kolom mulai `md` |
| Paginasi | Delapan kartu per halaman; tombol `Load more` hanya muncul bila masih ada sisa baris |
| Filter | Satu tombol `Filters`; panelnya berisi tiga sumbu `Account`, `Platform`, dan `Time range`, plus `Clear all` selama ada filter aktif |
| Mode pilih | `Select` di ujung baris filter; ketiga tab (`All`, `Published`, `Drafts`) tetap tersedia untuk hapus massal draf maupun pos terbit; tombol keluar `Done` |
| Dialog detail | Kartu balik dua sisi: sisi depan post dan karoselnya, sisi belakang caption, hashtag, dan fakta Ratio, Updated, Slides |

Aturan alur Content:

- Tab `All` menampilkan strip draf di atas kisi terbit. Tab `Published` dan `Drafts` menampilkan satu kisi 4:5 yang sama, tanpa strip.
- Paginasi delapan kartu per halaman dan tombol `Load more` hanya muncul bila ada sisa. Berpindah tab mengembalikan halaman ke yang pertama.
- Dialog detail menghitung lebar kartu dari rasio konten dan tinggi yang tersedia, lalu tinggi kartu dari lebar itu. Canvas 4:5, 1:1, dan 9:16 tidak pernah diregangkan; pada layar sempit kartu menyusut dengan rasio tetap. Footer akun 44px termasuk tinggi kartu, bukan bagian rasio canvas.
- Header Analytics punya tombol `Refresh metrics`; tidak ada jadwal atau polling metrik. Tombol memanggil `POST /api/v1/analytics/refresh`, menulis delta lifetime ke baris `post_metrics` hari ini, lalu memuat ulang `metrics` dan `series`. Cooldown 1 menit per publication mencegah tekan ganda membelanjakan panggilan Composio.
- Bila publikasi berstatus `FAILED` dan konten masih draf, sisi belakang kartu menampilkan `Retry publication`. Tombol memanggil `POST /api/v1/contents/publish` dengan id konten, lalu memuat ulang props; status `PENDING` dipantau `usePublicationWatch`.
- Kisi memakai satu bentuk baris datar untuk ketiga sumber tab, sehingga tab `Drafts` tidak memerlukan komponen kisi kedua.
- Pos dengan lebih dari satu slide ditandai ikon `Cards` di pojok kanan atas kartu, selalu terlihat dan tanpa hover. Badge ini juga muncul di strip draf, karena jumlah slide adalah fakta tentang pos, bukan sesuatu yang perlu dicari dengan menyorot kartu.
- Status duduk di atas gambar sebagai chip dengan latar token terang. Badge waktu tidak dipakai lagi: waktu relatif hanya berulang di dialog detail.
- Saat kursor atau fokus berada di kartu, gambar diredupkan oleh scrim token `--scrim` (hitam 55 persen, bukan warna mentah). Scrim tidak pernah menyala permanen di perangkat sentuh, karena di sana tidak ada hover untuk meninggalkannya.
- Setiap kartu dan status selalu berupa titik plus kata, bukan warna saja. Kartu adalah satu tombol dengan nama aksesibel berisi judul, status, waktu, dan isi chip tengah. Chip itu berisi ikon platform dan handle akun pada kisi, judul pada draf (tanpa ikon, karena di strip `meta` bukan akun), dan tampil saat kursor atau fokus berada di kartu, serta selalu tampil di perangkat sentuh.
- Kartu draf menukar chip tengahnya dengan dua tombol bulat 40 piksel saat disorot: `Edit` lalu `Delete`. Judul tidak diulang di tengah karena judul sudah menjadi nama aksesibel kartu. Kedua tombol berada di luar tombol kartu, karena tombol di dalam tombol bukan HTML yang sah. Tombol hapus membuka dialog konfirmasi dan baru menghapus setelah dikonfirmasi. Penghapusan memanggil endpoint JSON langsung dengan `fetch`, bukan router Inertia, karena router menampilkan balasan JSON sebagai dialog galat dan tidak pernah menjalankan `onSuccess`; daftar dimuat ulang dari props setelah server membalas.
- `Edit` membuka wizard Create dengan draf terisi: media, framing, judul, caption, dan hashtag diambil dari baris yang ditekan lewat `draftFromContent`, halaman Create membaca `?draft=<id>` dan langsung membuka wizard pada tahap Detail tanpa dialog akun atau mode.
- Satu konten hanya muncul satu kali. Bila satu konten punya beberapa percobaan publikasi, yang ditampilkan adalah percobaan `PUBLISHED`, bukan percobaan gagal yang lebih lama.
- Dialog detail adalah kartu yang bisa dibalik, bukan gambar di samping panel fakta. Sisi depan menampilkan post apa adanya — kanvas template, karosel, dan baris akun di bawahnya; sisi belakang memuat handle dan lokasi, judul, teks pembuka, caption, hashtag, catatan draf belum lengkap, lalu blok fakta Ratio, Updated, Slides di kaki. Menekan di mana pun pada kedua sisi membalik kartu seperti koin; tombol dan tautan mempertahankan kliknya, sehingga panah slide, tautan Instagram, dan tombol tutup tetap bekerja.
- Kartu berputar mendatar dengan panjang sisi mengikuti rasio post: `1/1` mendapat kartu hampir persegi, `4/5` kartu lebih tinggi, keduanya dibatasi `min(640px, 100dvh - 8rem)`. Dengan lebih dari satu slide, seretan mendatar milik karosel dan panah menjadi jalan melalui slide; keyboard hanya memindahkan slide saat kartu menghadap depan.
- Kartu diam: tidak mengikuti kursor, tidak bisa diseret, dan hanya berputar lewat satu transisi CSS 500ms tanpa overshoot. Kedua sisi menempel pada satu bidang tanpa slice, `translateZ`, atau bayangan, dan panel `Dialog` transparan sehingga kartu adalah satu-satunya permukaan.
- Setiap post baru dibuka menghadap depan pada cover. Pembungkus `Dialog` tetap dipakai untuk Escape, focus trap, dan pengembalian fokus, tetapi kartu adalah isinya, bukan panel terpisah.
- Kepala sisi belakang menyebut handle dan lokasi akun, bukan jenis konten dan mode draf. Badge status disembunyikan pada dialog Analytics, karena di sana semua pos sudah terbit.
- Chevron dan penghitung slide hanya muncul bila satu pos punya lebih dari satu slide. Posisi slide tidak lagi ditulis sebagai `1 / 3`; sebagai gantinya deretan titik, dengan posisi aktif penuh dan sisanya 60 persen. Teks `Slide n of m` tetap ada untuk pembaca layar lewat `aria-live`. Geser mendatar di trackpad dan usap di layar sentuh memindahkan slide, begitu pula tombol panah kiri dan kanan.
- Slide bergerak di atas satu track yang bergeser: slide berikutnya masuk dari tepi, bukan menimpa gambar sebelumnya di tempat. Transisi 300ms dan ikut mati oleh aturan `prefers-reduced-motion`.
- Satu flick trackpad memindahkan tepat satu slide, dan flick berikutnya langsung diterima tanpa cooldown. Yang memisahkan satu flick dari dua adalah bentuk aliran wheel, bukan timer: jeda 45ms mengakhiri flick, atau dorongan 40 ke atas setelah ekor inersia turun ke 12 ke bawah. Inersia yang menyusul sebuah flick tidak menambah slide. Tidak ada sapuan bertahap dan tidak ada timer yang harus ditunggu. Klik, tap, dan usap sentuh masing-masing tetap satu langkah.
- Gestur mendatar di atas kanvas milik carousel dan tidak boleh menggeser halaman. Listener wheel dipasang native dengan `passive: false` lewat callback ref, bukan `onWheel` React yang passive, sehingga `preventDefault` benar-benar berlaku sejak kartu pertama kali dibuka. Gestur vertikal tetap menggulir seperti biasa.
- Escape dan tombol tutup menutup dialog dan mengembalikan fokus ke kartu yang membukanya.
- Tidak ada kolom prompt di dialog detail. Teks ditulis di wizard Create.
- Tautan `Open in Instagram` hanya muncul bila pos terbit punya `publication_url`. Draf tidak menampilkan aksi apa pun.
- Keadaan kosong ada untuk strip draf dan kisi. Keadaan memuat belum punya tampilan karena props tiba bersama halaman; galat permintaan mutasi tampil sebagai toast Sonner.
- Judul `Drafts` dan `Published` tidak membawa angka. Jumlah sudah dibaca di tab, dan dua hitungan bisa berselisih begitu filter menyala.
- Filter adalah satu tombol `Filters` yang membuka panel tiga sumbu, bukan tiga `Select` sejajar. Tiga kontrol memakan lebar daftar di atasnya dan menumpuk jadi tiga baris di ponsel. Di dalam panel, tiap sumbu adalah satu tab (`Account`, `Platform`, `Time range`), sehingga panel setinggi satu sumbu saja, bukan tiga tumpukan; tingginya juga dibatasi `min(22rem, 100dvh - 8rem)` dengan gulir sendiri agar `Clear all` tetap terjangkau di layar pendek. Label tombol memuat ringkasan pilihan aktif beserta jumlah sumbu yang menyala, jadi daftar yang menyempit tetap terbaca tanpa membuka panel. `Clear all` hanya muncul di dalam panel saat ada filter aktif. Opsi di dalam panel berupa tombol, bukan `Select`: `Select` memindahkan popup-nya ke portal `body` dan dua lapisan portal itu bertabrakan fokus dan klik-luar.
- Opsi `Platform` hanya berisi platform yang benar-benar dipakai akun. Opsi tanpa data tidak ditawarkan.
- Rentang waktu memakai `activityWindow` dan `witaDate` yang sama dengan Analytics, jadi "7 hari" berarti jendela yang sama di kedua halaman. Baris tanpa tanggal hanya lolos saat `All time`.
- Filter akun mencocokkan pada handle, satu-satunya nilai yang sama di antara baris akun dan baris konten; keduanya memakai ruang id yang berbeda, jadi pencocokan lewat id akan gagal diam-diam.
- Mode pilih: selama aktif, ketiga tab (`All`, `Published`, `Drafts`) tetap tersedia sehingga operator dapat menghapus draf maupun pos terbit secara massal; tombol `Done` (dan ikon tutup pada bar lengket) mengakhiri mode pilih.
- Selama memilih, seluruh kartu menjadi area pilih: menekan gambar memilih kartu itu dan tidak membuka dialog. Kotak centang di pojok kiri atas adalah penanda, bukan satu-satunya sasaran klik. Kartu menyembunyikan pil status dan chip tengahnya karena tugasnya sedang memilih.
- `Select all` memilih seluruh kartu yang cocok dengan filter aktif pada tab yang dibuka (termasuk baris di balik `Load more`).
- `Delete selected` nonaktif bila tidak ada kartu terpilih dan memakai dialog konfirmasi yang menyebut jumlah draf serta pos terbit yang akan dihapus. Tidak ada aksi terbit massal di toolbar ini: penerbitan dimulai dari Create. Hapus memanggil endpoint JSON lewat `fetch`, lalu memuat ulang props, sehingga daftar tidak pernah berbeda dari data server.

### Alur Schedule

Schedule menempatkan draf pada hari, lalu jamnya ditulis pada kartunya sendiri. Kalender adalah layarnya; tidak ada drawer dan tidak ada dialog waktu terpisah.

| Bagian | Ketentuan |
| --- | --- |
| Tampilan | Tiga tab di toolbar: `Week` (tujuh kolom Senin–Minggu), `Month` (enam baris tujuh hari), dan `List` (post terpasang dikelompokkan per hari) |
| Toolbar | Panah sebelumnya/berikutnya dan `Today`; label menyebut rentang minggu (`2 – 8 Nov 2026`) atau nama bulan (`November 2026`) |
| Kotak hari | Sasaran lepas; kolom minggu `h-[28rem]`, kotak bulan `min-h-24` yang menampilkan jumlah post |
| Hari ini | Garis tepi `border-foreground`; tanggal hari ini ditulis `text-foreground`; kotak hari yang dipilih diisi `bg-foreground` dengan teks terbalik |
| Jam | `Input type="time"` di dalam kartu post, bisa diubah di tempat; draf tanpa jadwal menulis `Not scheduled` |
| Dialog tambah | Satu panel: pilih draf dengan gambar postalnya, `Starts`, dan `Spacing` (Together, 5, 15, 30, 60 menit); tidak ada daftar jam hasil hitungan, satu kalimat menjelaskan arti jaraknya |
| Ponsel | Baris tujuh tanggal di atas panel satu hari; tab tampilan disembunyikan di bawah `lg` karena ketiga tampilan akan terlihat sama |
| Banner | Tidak ada banner paket dan tidak ada banner akun di halaman ini |

Aturan alur Schedule:

- `.lg` ke atas kalender yang menjadi layar; di bawahnya satu panel hari dengan tombol `Add`, dan kotak hari di baris tanggal itu tetap menjadi sasaran lepas.
- Kotak hari adalah sasaran lepas (`onDragOver`, `onDragLeave`, `onDrop`). Saat kursor membawa draf di atasnya, garis putus-putusnya berubah ke `border-foreground`. Tidak ada drawer berisi draf di halaman ini: draf dipilih lewat dialog tambah.
- Penanganan jatuh menempatkan draf pada hari itu di jam pertama yang kosong — 09:00 pada hari depan, kuartal jam berikutnya hari ini — lalu jamnya diubah di kartu, tanpa dialog di antaranya. Penanganan itu sudah ada, tetapi belum ada elemen `draggable` di aplikasi, jadi saat ini semua penempatan lewat dialog tambah. Menekan `Add` atau kotak kosong membuka dialog tambah untuk hari itu. Isi `Starts` mengikuti aturan yang sama dengan penanganan jatuh.
- Draf yang sudah punya publikasi `PENDING`, `SUBMITTING`, `PUBLISHED`, atau `UNKNOWN` tidak bisa ditambahkan; barisnya tetap tampil dengan opasitas 60 persen dan satu kalimat alasan, bukan menghilang.
- `Spacing` menentukan jarak antar-konten dalam satu antrean: `Together` mengirim semuanya pada jam yang sama, pilihan lain menggeser tiap item sebesar menit itu.
- Hari yang sudah lewat menolak tambahan dan menampilkan toast.
- Mengubah jam pada kartu memanggil `PATCH /api/v1/publications/{id}/schedule`. Baris lokal yang belum punya id server (id negatif) hanya berubah di layar sampai `router.reload()` membawa baris asli. Kartu membawa tombol `Cancel` yang memanggil `POST /api/v1/publications/{id}/cancel`; kegagalan tampil sebagai toast.
- Kalender punya keadaan memuat (dua kerangka per kolom) dan galat (`role="alert"` dengan satu kalimat), di samping keadaan kosong per kolom (`Add`) dan keadaan halaman kosong saat belum ada draf maupun jadwal.
- Tautan judul kartu membuka halaman Content, bukan detail; jalur papan ketik tidak bergantung pada seret.

## 11. Status dan lencana

| Status | Tampilan |
| --- | --- |
| Content draft | Lencana outline netral, teks Draft |
| Content published | Lencana default hijau tenang, teks Published |
| Publication pending | secondary, teks Pending |
| Publication sending | secondary dengan indikator proses, teks Sending |
| Publication published | hijau tenang, teks Published |
| Publication failed | destructive, teks Failed |
| Publication unknown | kuning tenang, teks Unknown |
| Publication cancelled | outline, teks Cancelled |
| Sentiment positive | hijau tenang, ikon tren naik, teks Positive |
| Sentiment negative | destructive, ikon tren turun, teks Negative |
| Account connected | hijau tenang, teks Connected |
| Account needs reconnect | kuning tenang, teks Needs reconnect |
| Account disconnected | muted, teks Disconnected |
| Platform read only | outline, teks Read only |

Aturan: selalu ada teks, warna bukan satu-satunya penanda, satu lencana satu status, dan status yang sama selalu bergaya sama di semua modul.

## 12. Grafik

| Grafik | Bentuk | Keterangan |
| --- | --- | --- |
| Komposisi konten | Donat monokrom dengan legenda dan total di tengah | Draft dan Published |
| Aktivitas publikasi | Batang per hari selama empat belas hari, WITA | Hari dengan kegagalan memakai `--destructive` |
| Metrik Analytics | Dua area bertumpuk, gradien tinta ke transparan | Seri Likes memakai tinta penuh, Comments memakai tinta redup |
| Views Analytics | Satu area, gradien tinta ke transparan | Kartu sendiri karena views jauh lebih besar dari likes dan komentar |
| KPI Analytics | Angka besar dengan label dan satuan | Likes, Comments, Views, Total posts |

Aturan grafik: warna hanya dari token, bidang datar tanpa bayangan, kisi tipis memakai border, tooltip memuat nilai dan satuan, legenda hanya bila seri lebih dari satu, keadaan kosong menampilkan pesan bukan grafik kosong, dan setiap grafik punya judul dan ringkasan teks. Grafik Analytics sengaja monokrom atas permintaan Product Owner.

### Alur Analytics

Kepala halaman memuat judul dan deskripsi. Di bawahnya kontrol filter yang sama dengan halaman Content — satu tombol `Filters` berisi akun, platform, dan rentang waktu — lalu empat KPI, satu grafik gabungan, dan kisi post. Semuanya membaca filter yang sama, sehingga angka di layar selalu menggambarkan himpunan post yang sama.

Views, likes, dan comments berbagi satu kartu. Views memakai sumbu kiri karena lebih besar satu orde; likes dan comments memakai sumbu kanan. Tooltip menampilkan ketiganya, jadi satu kartu tetap terbaca tanpa seri yang menempel di garis nol.

Grafik tidak lagi punya kontrol periode sendiri. Rentang waktu dimiliki baris filter, jadi kartu tidak mungkin menampilkan rentang yang berbeda, dan "7 hari" berarti jendela yang sama seperti di halaman Content. Kartu hanya menulis rentangnya di deskripsi. Karena grafik selalu memplot sejumlah hari tetap, `All time` menggambar 90 hari terakhir dan kartunya menulis demikian — bukan "all time", yang akan menjanjikan lebih dari yang digambar. Grafiknya monokrom: Views dan Likes memakai `--color-foreground`, Comments memakai `--color-muted-foreground`, tanpa warna chart.

Dengan `All time`, kisi dan KPI memuat seluruh pos terbit, sedangkan grafik tetap menggambar 90 hari terakhir dan kartunya menulis rentang itu. Jendela tanpa metrik menampilkan keadaan kosong, bukan sumbu kosong: recharts menggambar bidang kosong untuk data kosong, dan pesan lebih jujur.

### Alur Sentiment

Sentiment menjawab satu pertanyaan: sudut apa yang bisa ditulis redaksi dari satu post sosial media atau artikel web yang ditempel operator. Halaman ini bekerja berbasis **Paste URL** (`SentimentUrlBar`), bukan pencarian keyword massal.

| Bagian | Ketentuan |
| --- | --- |
| Panel tempel URL | Satu label `Post or article URL`, kolom input `type="url"` (`noValidate` pada form) dengan ikon tautan, dan tombol `Scrape post` setinggi 44px |
| Kisi riwayat | Empat kolom di desktop, dua di tablet, satu di ponsel; kartu memuat media/video hasil scrape, ikon platform (Instagram, TikTok, YouTube, X, Facebook, Threads, Web), handle/sumber, potongan caption, dan umur post |
| Dialog detail | Handle dan metadata di kepala, media/video, caption, pemilih akun + Slides (1–5), dan dua tombol stance `Contra`/`Pro`; satu kolom `max-w-2xl` |
| Keadaan | Kosong sebelum ada URL yang di-scrape, memuat saat tombol menampilkan `Scraping…`, galat satu kalimat `role="alert"` di bawah kolom, terisi berupa kisi riwayat |

Aturan alur Sentiment:

- Scrape adalah mutasi eksplisit lewat `POST /api/v1/sentiment-posts`, bukan pemuatan halaman; membuka halaman tidak membelanjakan kuota penyedia.
- Menekan `Scrape post` saat kolom kosong menampilkan `Paste a post or article URL first.` dalam `role="alert"`. URL tidak valid (`http:`/`https:`) langsung menampilkan galat satu kalimat `role="alert"` di bawah kolom tanpa terblokir validasi bawaan browser.
- Selama scrape berjalan, tombol `Scrape post` nonaktif dengan label `Scraping…`. Galat validasi 422 atau kegagalan penyedia tampil sebagai satu kalimat `role="alert"` di bawah kolom, bukan banner terpisah.
- Pencarian keyword massal tidak termasuk dalam cakupan modul Sentiment tahap ini.
- Badge kelas selalu memuat teks dan ikon, bukan warna saja. Positive memakai `bg-brand text-brand-foreground`, Negative memakai `bg-destructive/10 text-destructive`.
- Kartu adalah satu tombol dengan nama aksesibel berisi handle, kelas, dan potongan caption. Hover mengangkat kartu 2px dan memperbesar gambar 1.02; `prefers-reduced-motion` mematikan keduanya.
- Dialog hanya satu lapisan. Dua kolom `Contra` dan `Pro` selalu tampil sejajar, karena keduanya pembanding, bukan tab. Kolom yang sesuai kelas ditandai `Suggested`, bukan dikunci; kedua tombol selalu aktif.
- Post dan artikel berbagi satu grid `References`. Post tampil lebih dulu sesuai rank, lalu artikel terbaru. Badge kiri atas menunjukkan `Positive`/`Negative`/`Unrated`; artikel juga membawa chip `Article` di kanan atas.
- Tombol `Find articles`/`Refresh articles` duduk di header grid dan memanggil pencarian langsung ke penerbit; saat berjalan menampilkan `Searching…`, dan hasil kosong menyebut 30 hari terakhir.
- Klik kartu post membuka `SentimentDetailDialog`; klik kartu artikel membuka `NewsArticleContentDialog`. Keduanya menawarkan Contra dan Pro.
- Detail artikel dan post sama-sama satu kolom `max-w-2xl`: header, badge kelas, cover dan teks, blok alasan, pemilih akun, lalu dua tombol stance. Akun dan `Slides` berada satu baris di desktop, menumpuk di ponsel; tidak ada teks bantuan nilai slide. Dialog post memakai tinggi tetap `min(52rem, 100dvh - 2rem)`; caption yang dibuka menggulir di dalam area caption, bukan mengubah tinggi dialog.
- Saat generate dimulai, detail ditutup dan `GenerationDialog` tersendiri terbuka. Dialog itu memakai `AiProcessView`: lima tahap Create, status Done/In progress, progress bar, Cancel, dan Try again. Setelah selesai, dialog langsung membuka wizard Create pada tahap Media; tidak ada layar Draft ready atau tombol Open in Create.
- Caption post yang panjang memakai `PostCaption`: area caption selalu `h-36` setelah terdeteksi panjang; `Read more` mengubah overflow menjadi `overflow-y-auto` tanpa mengubah tinggi, `Show less` mengembalikannya ke `overflow-hidden`. Caption pendek memakai tinggi alami tanpa kontrol. Header dan body dialog memakai flex; body `min-h-0 flex-1 overflow-y-auto`.
- Slot Contra/Pro memakai cover kecil 64×80 di samping judul, tipe, status, dan akun; input Slides tetap aktif agar Generate again dapat membuat konten baru dengan jumlah slide berbeda.
- Setiap kartu artikel membuka dialog artikel dengan cover, ringkasan, sumber, baris akun + Slides, dan dua stance Contra/Pro. Generate menutup detail dan menjalankan `GenerationDialog`; hasilnya Content draft yang dibuka lewat wizard Create.
- Pemilih artikel tidak ada di dialog post. Post hanya memakai caption dan stance; artikel dipakai saat operator menekan kartu artikel.
- Instruksi stance bukan satu-satunya pembeda: `stance` dikirim ke generation dan memilih system prompt Contra/Pro di server.
- Instruksi generation menyebut arah `against` atau `supporting` beserta artikel terpilih, sehingga Contra dan Pro tidak memakai prompt yang sama.
- Slide penutup berisi judul kesimpulan, closing text, dan tombol tetap `Simpan & Bagikan`; tidak ada badge kategori, handle, atau panel CTA lama. `CtaCopy` menolak URL, sumber berita, artikel, handle, akun lain, dan ajakan engagement sebelum versi AI disimpan.
- Pemilih `Create with` menentukan akun dan template untuk draft baru. Tanpa akun terhubung, kedua tombol nonaktif dan dialog menautkan ke Accounts.
- Slot kosong menampilkan satu kalimat arahan dan tombol `Generate contra content`/`Generate pro content`. Tombol menjalankan pipeline Create, bukan penulis teks terpisah.
- Detail post dan artikel punya input `Slides` 1–5; 1 menjadi Single Image, 2–5 menjadi Carousel.
- Selama berjalan, `GenerationDialog` menampilkan `AiProcessView` yang sama dengan wizard Create: lima tahap, spinner, dan progress bar. Error muncul di view itu dan `Try again` tersedia.
- Slot selesai menampilkan gambar, headline, format Content, status draft, `Open in Create`, dan `Generate again`. Tidak ada `Copy` caption.
- `Open in Create` menyimpan draft ke jalur `sessionStorage` yang sama dengan modul Content lalu membuka wizard; draft tetap dapat disunting dan diterbitkan dari sana.
- Menulis satu slot tidak menyentuh slot lain dan tidak menutup dialog. Satu stance hanya memiliki satu Content; generate ulang menambah versi AI di Content yang sama.
- Galat generasi tampil di dalam dialog dan slot lama tetap utuh. Seed Content yang gagal tidak digandakan; `Generate again` memakai Content yang sama.
- Judul dialog memakai serif lewat `DialogTitle`; handle, label kolom, isi draf, dan tombol memakai sans. Angka like/komentar memakai mono tabular.
- Tidak ada paginasi; server mengirim maksimum 60 post per keyword. Peringatan hasil sebagian ditampilkan sebagai toast sebelum halaman dimuat ulang.

### Tab

Setiap tab di sistem memakai `Tabs`, `TabsList`, `TabsTrigger`, dan `TabsContent` dari `resources/js/components/ui/tabs.tsx`, bukan `Button` dengan `role='tab'` buatan sendiri. Varian `line` dipakai untuk tab halaman dan dialog; `TabsList` memakai `min-h-14` dengan `p-1` sehingga setiap `TabsTrigger` setinggi 44 piksel, target sentuh minimum. Daftar yang ada: tab Content (`All`, `Published`, `Drafts`), tab Detail di wizard (`Text`, `Caption`), dan tab panel filter (`Account`, `Platform`, `Time range`). Kontrol periode Analytics sudah tidak ada, dan tab `Info`/`Template` di detail Accounts sudah digantikan dua kolom.

Pemilih tampilan kalender Schedule adalah pengecualian yang disengaja: `Week`, `Month`, dan `List` adalah tiga bentuk untuk data yang sama, bukan isi tab yang berbeda, dan tombolnya memakai `role='tab'` di atas `Button` kecil agar tetap muat satu baris dengan panah dan `Today` di toolbar. Di bawah `lg` pemilih itu disembunyikan karena ketiga tampilan akan terlihat sama.

Kartu Analytics sengaja berbeda dari kartu Content, karena pekerjaannya berbeda. Kartu Content menjawab "ini apa dan di mana": pil status dan chip ikon platform plus handle akun di tengah gambar. Kartu Analytics menjawab "seberapa bagus hasilnya": pil status dibuang, lalu views, suka, dan komentar muncul di tengah gambar sebagai satu chip saat kartu disorot, dan tetap tampil di perangkat sentuh karena hover tidak ada. Keduanya memakai scrim gelap yang sama saat disorot.

Menekan kartu membuka dialog detail yang sama dengan modul Content, ditambah blok views, likes, dan komentar di bawah baris Ratio, Updated, dan Slides. Blok itu opsional: halaman Content tidak mengirim angka, jadi dialognya tetap seperti semula. Badge status juga hanya muncul saat angka tidak dikirim, karena kisi Analytics hanya memuat pos terbit.

## 13. Kanvas template

| Aturan | Ketentuan |
| --- | --- |
| Lebar | 1080 piksel tetap |
| Rasio | Draf yang memilih, bukan template: `4/5` adalah bawaan, `1/1` tetap tersedia dan memakai faktor 0.85. Satu template menggambar rasio apa pun |
| Huruf | Archivo |
| Skala teks | 1 sampai 100 persen per kolom; 100 adalah ukuran dasar template |
| Kolom | Judul cover, teks pembuka, judul poin, penjelasan, CTA |
| Kredit | Sumber berita opsional; baris `Sumber:` di kanan atas kanvas. Checkbox `Show news source` ada di tab Text slide 1; checkbox `Write source in the caption too` ada di bawah caption. Photo credit tidak lagi ditampilkan atau diminta |
| Editorial Card | Kartu putih auto-height di atas foto, handle akun kapital, tombol Simpan/Bagikan/Notifikasi; tanpa counter |
| Penutup | Judul kesimpulan, closing text, tombol `Simpan & Bagikan`; tanpa badge/handle |
| Perataan | Isi rata kanan kiri; judul, tag, CTA, dan handle rata kiri |
| Media | object-contain; gambar tidak dipotong |
| Atribusi | Sumber gambar tampil di kanvas dan, bila dipilih, di caption sebagai `Sumber:`; caption tidak menduplikasi baris yang sudah ada |
| Tema | Kanvas tidak mengikuti tema gelap aplikasi |
| Bila teks meluap | Bungkus dulu, kecilkan sampai batas minimum, lalu tolak dengan saran regenerasi. Pemotongan teks tidak pernah menjadi hasil akhir |

## 14. Aksesibilitas

| Syarat | Ketentuan |
| --- | --- |
| Fokus | Terlihat di semua elemen interaktif |
| Papan ketik | Dialog, menu, dan wizard bisa dioperasikan tanpa tetikus |
| Label | Setiap input punya label terhubung |
| Tombol ikon | Punya nama aksesibel |
| Kontras | Teks normal minimal 4,5 banding 1 |
| Target sentuh | Minimal 44 piksel |
| Gerak | Menghormati `prefers-reduced-motion` |
| Status | Tidak pernah hanya warna |
| Judul | Satu h1, lalu h2 tanpa melompat |
| Galat | Pesan dekat input dan menjelaskan cara memperbaiki |

## 15. Larangan

- Memakai pustaka antarmuka selain shadcn dan Base UI.
- Memakai ikon selain Phosphor.
- Memakai warna langsung di komponen.
- Memakai radius acak di luar skala.
- Menaruh primitif di luar `resources/js/components/ui`.
- Menampilkan data contoh sebagai data nyata.
- Menyembunyikan keadaan kosong atau galat.
- Menulis teks antarmuka dalam bahasa Indonesia.

## 16. Pemeriksaan tampilan

| Langkah | Perintah |
| --- | --- |
| Tipe | `npx tsc --noEmit` |
| Lint | `npx eslint resources/js` |
| Build | `npm run build` |
| Ukuran | 375, 768, 1280, dan 1440 piksel |
| Keadaan | Kosong, memuat, galat, dan terisi |
| Papan ketik | Telusuri seluruh halaman dengan Tab |
| Tema | Terang dan gelap |
