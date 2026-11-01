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

Seluruh teks antarmuka memakai bahasa Inggris. Ini berlaku untuk judul halaman, label, tombol, pesan galat, nama status, dan teks bantu.

| Contoh | Penulisan |
| --- | --- |
| Nama modul | Dashboard, Content, Create, Accounts, Publication, Analytics |
| Status konten | Draft, Published |
| Status publikasi | Pending, Sending, Published, Failed, Unknown, Cancelled |
| Tombol utama | Save draft, Schedule, Publish now, Retry |
| Pesan galat | We could not save this draft. Check your connection and try again. |

Tidak ada teks Indonesia di antarmuka. Istilah domain mengikuti nama kode yang sudah ada.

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
| Sidebar desktop | Enam tujuan berlabel bahasa Inggris |
| Keadaan diam | Rel ikon yang menyatu dengan latar halaman |
| Saat kursor masuk | Rel melebar sebagai lapisan di atas konten, dengan latar dan bayangan sendiri |
| Penanda aktif | Ikon tujuan aktif memakai berat fill; latar baris tidak diwarnai |
| Konten | Tidak boleh bergeser saat sidebar melebar |
| Navigasi bawah | Di bawah 768 piksel; lima slot pertama, Analytics lewat menu More |
| Palet perintah | Hanya memuat tujuan yang ada |
| Rute aktif | Rute persis menang atas awalan; wizard tetap menandai Content |
| Remah roti | Tidak dipakai |
| Tombol tema | Di header; pilihan diingat dan diterapkan sebelum tampilan pertama |
| Judul halaman | Lewat `SimediaPageHeader` berisi judul, deskripsi, dan aksi |

Urutan tujuan: Dashboard, Content, Create, Accounts, Publication, Analytics. Create tetap menjadi tujuan di sidebar dan membuka menu platform.

## 7. Daftar platform

| Platform | Tampilan | Bisa dipilih untuk terbit |
| --- | --- | --- |
| Instagram | Ikon dan label | Ya, bila akun terhubung |
| TikTok | Ikon dan label Read only | Tidak |
| X | Ikon dan label Read only | Tidak |
| Threads | Ikon dan label Read only | Tidak |
| Facebook | Ikon dan label Read only | Tidak |
| YouTube | Ikon dan label Read only | Tidak |

Satu daftar konfigurasi menjadi sumber label, ikon, dan status untuk Accounts, Publication, dan Analytics. Label Read only harus berupa teks, bukan hanya warna.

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
| Wizard | ContentWizard, WizardStepNav, ContentSummary, MediaPicker, MediaCarousel, ImageFramingPicker, VersionSelector, TextSizeStepper |
| Create | CreateModeDialog, CreateAccountDialog, CreateSourceDialog, CreatePickDialog, CreateAiProcessDialog |
| Publikasi | DraftStrip, PublicationBento, ContentDetail |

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
| Dashboard | Kepala halaman, kartu ringkasan, grafik komposisi konten, grafik aktivitas empat belas hari, daftar terbit terbaru | Membuka Create |
| Content | Kepala halaman, filter status dan pencarian, daftar kartu, paginasi | Membuat konten atau membuka detail |
| Create | Kepala halaman, langkah wizard, panel isi, ringkasan | Menyimpan draft |
| Accounts | Kepala halaman, daftar platform dan akun, status, alur menghubungkan | Menghubungkan akun |
| Publication | Kepala halaman, strip draf bergulir horizontal, bento publikasi | Membuka detail |
| Analytics | Kepala halaman, ringkasan akun dan periode, daftar pos, detail pos | Memilih periode |

Aturan pola:

- Filter berada di atas daftar dan tidak hilang saat daftar kosong.
- Kartu dan baris konsisten antar modul.
- Paginasi tampil bila halaman lebih dari satu.
- Detail tampil di dialog atau halaman, tidak pernah dialog bertumpuk.
- Aksi merusak memakai dialog konfirmasi dan tombol destructive.
- Hasil aksi memakai Sonner, bukan alert halaman.
- Keadaan kosong menjelaskan sebab dan tindakan berikutnya.

### Alur Create

Create dibuka sebagai rangkaian dialog berurutan, bukan satu layar panjang. Setiap tahap punya lebar tetap dan menutup sebelum tahap berikutnya muncul.

| Urutan | Tahap | Lebar | Isi |
| --- | --- | --- | --- |
| 1 | Accounts | 420px | Daftar akun Instagram, cek di baris terpilih, status tertulis |
| 2 | Create content | 420px | Dua baris mode: Manual dan Generate with AI |
| 3 | Choose a source | 510px | Baris `Slides` (1–5) selebar konten, label kiri dan input menempel tepi kanan; di atas dua baris From an article dan From Instagram; hanya pada jalur Generate with AI |
| 4 | Pick an article / Pick an post | 770px | Kotak gulir horizontal kartu ala feed: gambar 4:3, judul tiga baris, waktu relatif, sumber dengan inisial dan titik tiga; cek di pojok saat terpilih; baris Start from scratch |
| 5 | Generate with AI | 770px | Lima tahap berurutan dengan bar progres datar, lalu wizard terbuka |
| 6 | CreateWizard | 510px dan 770px | Media, Detail, Publication; lebar mengikuti tahap |

Aturan alur Create:

- Dialog tahap 1–3 memakai cangkang yang sama: judul `text-2xl` serif, deskripsi `text-sm`, baris dengan garis bawah, fokus `ring-2 ring-ring` di dalam baris.
- Dialog tahap 4 selebar tahap Detail wizard (770px) karena kartu referensi dinilai dari gambarnya.
- Kotak gulir horizontal memakai `snap-x snap-mandatory`, scrollbar tersembunyi, kartu `shrink-0`.
- Kartu terpilih ditandai cek di pojok dan garis tepi `border-ring`; latar kartu tidak berubah, sama dengan baris akun.
- Kartu referensi berbentuk kartu feed: gambar `4:3` di atas, judul maksimal tiga baris, lalu waktu relatif dan nama sumber di kaki. Tiga baris judul selalu dicadangkan dan kaki kartu memakai `mt-auto`, sehingga waktu dan nama sumber sejajar di semua kartu.
- Baris `Start from scratch` selalu ada agar jalur Generate with AI tidak terjebak bila tidak ada referensi yang dipilih.
- Draf yang terisi dari referensi langsung membuka tahap Detail.
- `Manual` melewati tahap 3 dan 4 sepenuhnya.
- Panah kiri di tahap Media meninggalkan wizard dan kembali ke tahap pembuka; bila draf sudah berubah, muncul dialog konfirmasi yang sama dengan tombol tutup.
- `Next` di tahap Media tidak berjalan tanpa gambar; notice menyebut `Add a photo` dan kotak unggah mendapat fokus.
- `Cover title`, `Opening text`, dan `Hashtags` wajib pada Single Image maupun Carousel, karena kanvas menggambar ketiganya di kedua format. Notice harus menyebut kolom yang kosong sebelum cabang format, bukan setelahnya.
- Jumlah slide diisi di tahap pemilihan sumber, bukan di dalam wizard. Nilai di atas lima dikoreksi saat diketik, sehingga kolom tidak pernah menampilkan angka yang tidak bisa ditampung draf.
- Baris Slides memakai lebar penuh konten dengan label di kiri dan input di tepi kanan, supaya tidak ada bidang kosong di samping input dan tepi kanannya sejajar baris sumber di bawahnya.
- Strip kartu referensi memakai `scroll-pl-5`: dialog memfokuskan kartu pertama saat terbuka, dan tanpa scroll padding browser menggulirnya sehingga padding kiri strip habis.
- Tahap Generate with AI memakai bar progres datar tanpa gradien; tahap yang berjalan ditandai lingkaran berputar dan kata `In progress`, yang selesai ditandai cek dan `Done`.
- Hasil generate mendarat di tahap Media supaya gambar yang dihasilkan terlihat pertama, baru Detail dengan teks yang sudah terisi.
- Semua dialog Create memasang `disablePointerDismissal`: klik di luar dialog tidak menutupnya. Hanya tombol tutup, `Prev`, atau Escape yang menutup, supaya klik nyasar tidak membuang draf yang sudah diisi.

### Alur Publication

Publication menampilkan pekerjaan yang masih di tangan lebih dulu, lalu yang sudah terbit. Detail konten berada di halaman sendiri, bukan dialog.

| Bagian | Ketentuan |
| --- | --- |
| Strip draf | Satu baris bergulir horizontal; kartu potret 212px, gambar 4:5, `snap-x snap-mandatory`, scrollbar tersembunyi |
| Bento publikasi | Kisi 4 kolom `gap-3`, sel 279px; hanya kartu terbaru yang besar, `2×2` (570px) |
| Halaman detail | `/simedia/content/{id}`, dua kolom `minmax(0,1fr)` dan `24rem`, dipisah mulai `lg` |

Aturan alur Publication:

- Label, status, dan waktu draf ditulis di badan kartu, bukan di atas gambar. Scrim di atas gambar membutuhkan warna gelap tetap, dan aturan token melarang warna mentah.
- Setiap kartu dan baris status selalu berupa titik plus kata, bukan warna saja.
- Lima kartu publikasi mengisi dua baris penuh sehingga setiap baris menutup ke tepi kontainer; kisi tidak memakai `grid-flow-dense`.
- Satu konten hanya muncul satu kali. Bila satu konten punya beberapa percobaan publikasi, yang ditampilkan adalah percobaan `PUBLISHED`, bukan percobaan gagal yang lebih lama.
- Rel gambar mini, panah, dan penghitung slide hanya muncul bila slide lebih dari satu. Rel berperan sebagai `tablist` dengan satu tab yang masuk urutan Tab.
- Panel detail memakai `<details>` dengan tiga bagian: Caption, References, dan Details; hanya Caption yang terbuka awal. Tidak ada primitif baru.
- Tidak ada kolom prompt di panel detail. Teks ditulis di wizard Create.
- Lebar kolom media dibatasi agar gambar muat dalam satu layar; rasio aspek yang menentukan tingginya, jadi batasnya dipasang pada lebar, bukan tinggi.
- Aksi di kaki panel mengikuti keadaan sebenarnya: `Edit draft` untuk draf, `Open in Instagram` untuk pos terbit yang punya tautan, dan teks redup `Link not available yet` selain itu. Draf baru tidak dibuka untuk pos yang sudah terbit.
- Kedua bagian punya keadaan kosong sendiri; keadaan memuat dan galat belum bisa muncul tanpa backend.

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
| Account connected | hijau tenang, teks Connected |
| Account needs reconnect | kuning tenang, teks Needs reconnect |
| Account disconnected | muted, teks Disconnected |
| Platform read only | outline, teks Read only |

Aturan: selalu ada teks, warna bukan satu-satunya penanda, satu lencana satu status, dan status yang sama selalu bergaya sama di semua modul.

## 12. Grafik

| Grafik | Bentuk | Keterangan |
| --- | --- | --- |
| Komposisi konten | Donat dengan legenda dan total di tengah | Draft dan Published |
| Aktivitas publikasi | Batang per hari selama empat belas hari | Waktu WITA |
| Metrik Analytics | Angka besar dengan label dan satuan | Metrik yang tidak tersedia ditandai tidak tersedia |

Aturan grafik: warna hanya dari token chart, bidang datar tanpa bayangan, kisi tipis memakai border, tooltip memuat nilai dan satuan, legenda hanya bila seri lebih dari satu, keadaan kosong menampilkan pesan bukan grafik kosong, dan setiap grafik punya judul dan ringkasan teks.

## 13. Kanvas template

| Aturan | Ketentuan |
| --- | --- |
| Lebar | 1080 piksel tetap |
| Rasio | 4:5 dan 1:1; rasio 1:1 memakai faktor 0.85 |
| Huruf | Archivo |
| Skala teks | 85 sampai 120 persen per kolom |
| Kolom | Judul cover, teks pembuka, judul poin, penjelasan, CTA |
| Perataan | Isi rata kanan kiri; judul, tag, CTA, dan handle rata kiri |
| Media | object-contain; gambar tidak dipotong |
| Atribusi | Sumber gambar tampil di kanvas dan di caption |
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
