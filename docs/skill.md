# Panduan kerja agen

Dokumen ini adalah batas kerja dan standar kode untuk agen yang menulis kode simedia. Dokumen ini tidak menggantikan PRD, architecture, design, atau workflow; keempatnya harus dibaca lebih dulu.

## 1. Urutan baca

1. `AGENTS.md` di root repo.
2. `docs/README.md`.
3. `docs/PRD.md`.
4. `docs/architecture.md`.
5. `docs/design.md`.
6. `docs/workflow.md`.
7. `docs/todo.md`.

## 2. Peran

| Peran | Tugas | Batas |
| --- | --- | --- |
| Product Owner | Menentukan, mengaudit, menyetujui | Otoritas akhir |
| Claude | Frontend, backend, dokumen setelah audit, commit setelah persetujuan | Mengikuti dokumen |
| Hermes | Dokumen awal | Tidak menulis kode |

## 3. Alat

| Alat | Bentuk | Keadaan | Dipakai untuk |
| --- | --- | --- | --- |
| superpowers | Plugin | Aktif | Perencanaan modul, TDD backend, debugging |
| impeccable | Plugin | Aktif | Mengarahkan, memoles, dan mengaudit tampilan |
| ponytail | Plugin | Aktif | Gaya kode bawaan, tinjauan diff, audit repo |
| Laravel Boost | Server alat | Aktif | Skema basis data, query baca, pencarian dokumentasi Laravel |

Aturan alat:

- Hanya tiga plugin di atas yang dipakai untuk pekerjaan fitur. Alat lain tidak dipakai dan tidak boleh dicantumkan sebagai bukti.
- Hanya sebut alat yang benar-benar dipakai.
- Alat tidak boleh mengalahkan dokumen.
- Laporan menyebut alat yang dipakai.
- Menambah alat baru memerlukan persetujuan Product Owner.
- Kegagalan alat dilaporkan apa adanya, bukan dikarang.

## 4. Peta alat per tahap

| Tahap | Alat |
| --- | --- |
| Dokumentasi awal | Hermes tanpa plugin kode |
| Perencanaan modul | superpowers |
| Arah desain dan penulisan frontend | impeccable dan ponytail |
| Penyelesaian frontend | impeccable |
| Tinjauan frontend | ponytail |
| Audit modul | Product Owner |
| Komit | Setelah perintah Product Owner |
| Perencanaan backend | superpowers |
| Penulisan backend | TDD superpowers dan ponytail |
| Penyelesaian backend | ponytail |
| Integrasi ujung ke ujung | debugging superpowers, ponytail, dan impeccable |
| Akhir tahap | ponytail-audit dan audit impeccable |

## 5. Urutan per fitur frontend

| Langkah | Kegiatan |
| --- | --- |
| 1 | Membaca dokumen modul |
| 2 | Merencanakan dengan superpowers |
| 3 | Menentukan arah tampilan dengan impeccable, disaring design.md |
| 4 | Menulis kode dengan ponytail dan komponen shadcn, Phosphor, serta token |
| 5 | Memoles dengan impeccable |
| 6 | Menjalankan audit impeccable dan memperbaiki temuan nyata |
| 7 | Meninjau diff dengan ponytail-review |
| 8 | Memeriksa sendiri formulir, unggahan, dan sesi memakai aturan di dokumen ini |
| 9 | Melaporkan modul dan alamat audit |
| 10 | Setelah putusan sesuai, memperbarui architecture, design, dan todo |
| 11 | Melakukan commit per fitur setelah Product Owner memerintahkan |

## 6. Urutan per fitur backend

| Langkah | Kegiatan |
| --- | --- |
| 1 | Membaca PRD, architecture, dan todo |
| 2 | Merencanakan dan menyusun daftar test dengan superpowers |
| 3 | Menulis test Pest yang gagal |
| 4 | Menulis kode minimal dengan ponytail sampai test lulus |
| 5 | Memeriksa sendiri autentikasi, media, AI, dan publikasi memakai aturan di dokumen ini |
| 6 | Meninjau diff dengan ponytail-review |
| 7 | Memperbarui architecture dan todo |
| 8 | Melakukan commit per fitur setelah test lulus, dokumen diperbarui, dan Product Owner memerintahkan |

## 7. Standar frontend

| Hal | Ketentuan |
| --- | --- |
| Kerangka | React 19 lewat Inertia.js, dibangun Vite |
| Bahasa | TypeScript ketat; tidak ada `any` |
| Komponen halaman | Menerima data lewat props dari pengendali Laravel |
| Gaya | Tailwind dan token; tanpa CSS terpisah tanpa alasan |
| Label | Terlihat; pesan galat dekat input |
| Dialog | Fokus terkunci dan bisa ditutup dengan Escape |
| Angka | Format Inggris dengan satuan jelas |
| Waktu | Tampil WITA, simpan UTC |
| Teks contoh | Tidak ada lorem ipsum pada hasil akhir |
| Ikon | Phosphor ukuran 16 atau 20 |
| Gambar | Komponen gambar React dengan atribut lebar dan tinggi yang jelas |
| Bahasa antarmuka | Seluruhnya bahasa Inggris |
| Larangan | Halaman tidak mengambil data sendiri saat dirender; data datang dari props |

Struktur target:

| Folder | Isi |
| --- | --- |
| `resources/js/pages` | Komponen halaman per rute |
| `resources/js/layouts` | Shell, sidebar, header, navigasi bawah |
| `resources/js/components/simedia` | Komposisi simedia |
| `resources/js/components/ui` | Primitif shadcn |
| `resources/js/configs` | Navigasi, tema, daftar platform, katalog template |
| `resources/js/lib` | Logika murni |
| `resources/js/types` | Tipe data |
| `resources/css` | Token Tailwind dan tema |
| `resources/views` | Berkas Blade akar Inertia |

Tidak ada folder `actions/`: pemanggil API untuk mutasi berada di `lib/` dan di halaman yang memakainya.

Aturan data halaman:

- Data baca dikirim pengendali Laravel sebagai props halaman.
- Data contoh berasal dari seeder; tidak ada data contoh di `resources/js`.
- Mutasi memakai aksi Inertia atau `fetch` ke `/api/v1`, lalu Inertia memuat ulang props.
- Halaman tidak menyimpan salinan status yang sudah dimiliki backend.

Alur data: pengendali mengirim data nyata dari basis data sebagai props, halaman merender.

## 8. Standar backend

| Hal | Ketentuan |
| --- | --- |
| Kerangka | Laravel 13, PHP 8.4 |
| Format | Laravel Pint |
| Test | Pest dengan feature test untuk alur utama |
| Validasi | Di FormRequest, bukan di pengendali |
| Keluaran | Eloquent API Resource |
| Kepemilikan | Policy dan query terbatas pengguna |
| Status publikasi | Perubahan status memakai transaksi dan kunci baris |
| Idempotensi | Publikasi tidak boleh menghasilkan terbit ganda |
| Rahasia | Tidak ada kunci di kode, dokumen, atau log |
| Dependency | Tidak diubah tanpa persetujuan Product Owner |
| Migrasi | Tidak boleh mengubah migrasi lama; buat migrasi baru |
| Bahasa pesan API | Bahasa Inggris |

## 9. Test backend wajib

| Area | Test |
| --- | --- |
| Autentikasi | Masuk benar, masuk salah, sesi, CSRF, CORS |
| Konten | Daftar, detail, buat, ubah, hapus, paginasi |
| Versi | Daftar, pilih, ubah versi AI |
| Media | Unggah sah, unggah tidak sah, proxy gambar publik |
| Teks AI | Berhasil, gagal, batas laju, kepemilikan |
| Gambar AI | Berhasil, gagal, batch, batas laju |
| Akun | Hubungkan, verifikasi, hubungkan ulang, hapus, kepemilikan |
| Publikasi | Jadwal, terbit, gagal, batal, ulang, rekonsiliasi |
| Dashboard | Agregasi, zona waktu, cache |
| Analytics | Metrik tersedia, metrik tidak tersedia, kepemilikan |

Aturan test:

- Satu fitur satu bukti.
- Kasus negatif 401, 403, 404, dan 422 diuji bila relevan.
- Uji aturan bisnis, bukan hanya jalur bahagia.
- Test ditambahkan bersama fitur.
- Test tidak boleh dihapus tanpa persetujuan.
- Frontend tidak memakai test otomatis; verifikasinya type check, lint, build, dan audit.
- Jangan mengklaim lulus tanpa menjalankan perintahnya.

## 10. Audit

Kriteria dan putusan audit sama dengan `workflow.md`. Putusan audit adalah milik Product Owner, bukan agen.

## 11. Dokumentasi

| Dokumen | Boleh diubah oleh | Syarat |
| --- | --- | --- |
| architecture.md | Claude | Setelah putusan sesuai |
| design.md | Claude | Setelah putusan sesuai |
| todo.md | Claude | Setelah putusan sesuai |
| PRD.md | Product Owner | Persetujuan |
| workflow.md | Product Owner | Persetujuan |
| skill.md | Product Owner | Persetujuan |
| README.md | Product Owner | Persetujuan |
| AGENTS.md | Product Owner | Persetujuan |

### Batas kerja per perintah

| Aturan | Ketentuan |
| --- | --- |
| Commit | Jangan langsung commit. Kerjakan, laporkan hasil dan diff, lalu tunggu perintah Product Owner |
| Frontend | Jangan mengubah `resources/js` bila perintah hanya menyebut backend, dokumen, atau test. Perubahan frontend hanya bila diperintahkan atau disetujui |
| Scope | Kerjakan hanya yang diperintahkan. Temuan di luar scope dilaporkan, bukan dikerjakan, dan tidak ikut di-commit |
| File di luar scope | Jangan menyentuh berkas yang tidak diperlukan untuk menyelesaikan perintah |

Aturan dokumen:

- Bahasa Indonesia sederhana dan tabel.
- Tidak ada dokumen baru di luar daftar.
- Dokumen harus sesuai kode.
- Status selesai wajib punya bukti.
- Selisih dicatat lalu diperbaiki.

## 12. Larangan

| Larangan | Pengecualian |
| --- | --- |
| Commit tanpa perintah Product Owner | Perintah tegas Product Owner |
| Mengubah frontend di `resources/js` tanpa perintah Product Owner | Perintah tegas Product Owner |
| Mengerjakan di luar scope yang diperintahkan | Perintah tegas Product Owner |
| Menulis kode sebelum dokumen disetujui | Tidak ada |
| Menulis backend sebelum modul depan selesai | Tidak ada; urutan sudah diubah menjadi per modul, bukan backend di akhir |
| Memanggil backend dari prototipe | Tidak ada |
| Menambah pustaka antarmuka atau ikon | Persetujuan Product Owner |
| Mengubah PRD, workflow, skill, README, AGENTS | Persetujuan Product Owner |
| Membuat dokumen baru di luar daftar | Persetujuan Product Owner |
| Commit tanpa test lulus, audit, atau dokumen | Tidak ada |
| Amend, rebase, paksa dorong, atau membuat tag | Persetujuan Product Owner |
| Menghapus test backend | Persetujuan Product Owner |
| Menjalankan `migrate:fresh` atau menghapus seluruh isi database | Perintah tegas Product Owner |
| Menulis rahasia di dokumen, log, atau commit | Tidak ada |
| Publikasi nyata tanpa persetujuan | Persetujuan Product Owner |
| Mengklaim hasil tanpa menjalankan perintah | Tidak ada |
| Menampilkan data contoh sebagai data nyata | Tidak ada |
| Menulis teks antarmuka dalam bahasa Indonesia | Tidak ada |
| Menghubungkan platform selain Instagram pada tahap ini | Persetujuan Product Owner |

## 13. Definisi selesai modul

| Syarat | Bukti |
| --- | --- |
| Rute dan navigasi benar | Audit |
| Empat keadaan data tampil | Audit |
| 375, 768, 1280, dan 1440 piksel lulus | Audit |
| Aksesibilitas dasar lulus | Audit papan ketik dan label |
| Hanya shadcn dan Phosphor | Pemeriksaan kode |
| Type check, lint, dan build lulus | Keluaran perintah |
| Test backend lulus | Keluaran perintah |
| Dokumen diperbarui | architecture, design, todo |
| Putusan sesuai | Catatan audit |
| Commit per fitur | Riwayat git |

## 14. Format laporan

Laporan memuat status, perubahan, bukti, alamat audit, dokumen, hambatan, dan satu langkah berikutnya.
