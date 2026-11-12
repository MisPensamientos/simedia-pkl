# Alur kerja simedia

Dokumen ini menjelaskan peran, tahap kerja, audit, aturan commit, dan lingkungan pengembangan.

## 1. Peran

| Peran | Tugas | Batas |
| --- | --- | --- |
| Product Owner | Menentukan, mengaudit, menyetujui, menetapkan aturan commit | Otoritas akhir |
| Claude | Menulis kode frontend dan backend, memperbarui dokumen setelah audit, melakukan commit setelah persetujuan | Mengikuti dokumen dan keputusan Product Owner |
| Hermes | Menulis dokumen awal tahap pertama | Tidak menulis kode dan tidak memperbarui dokumen tanpa perintah |

## 2. Tahap kerja

Alur simedia berbeda dari sistem lama. Backend dikerjakan per modul, bukan setelah semua modul depan selesai.

| Tahap | Nama | Pelaksana | Keluaran | Syarat lanjut |
| --- | --- | --- | --- | --- |
| 1 | Dokumentasi awal | Hermes | Dokumen produk, arsitektur, desain, alur kerja, batas agen, status | Dokumen disetujui Product Owner |
| 2 | Fondasi dan sidebar | Claude | Token, komponen dasar, shell, navigasi, tema | Build lulus dan siap audit |
| 3 | Prototipe per modul | Claude | Rute, tampilan, komponen, data contoh | Modul siap audit |
| 4 | Audit modul | Product Owner | Putusan sesuai, sebagian sesuai, atau tidak sesuai | Putusan sesuai |
| 5 | Integrasi backend per modul | Claude | Endpoint, layanan, test Pest | Seluruh test lulus |
| 6 | Dokumen dan commit | Claude | Dokumen diperbarui, commit per fitur | Dokumen sesuai kode |
| 7 | Integrasi ujung ke ujung | Claude | Frontend memakai API nyata | Alur ujung ke ujung lulus |
| 8 | Arsip sumber | Claude | Repo sumber diarsipkan | Persetujuan Product Owner |

## 3. Urutan modul

| Urutan bangun | Modul | Alasan |
| --- | --- | --- |
| 1 | Fondasi dan sidebar | Dipakai semua modul |
| 2 | Content | Sumber data untuk Create dan Schedule |
| 3 | Create | Menghasilkan draft yang dipakai publikasi |
| 4 | Accounts | Tujuan terbit yang dipakai publikasi |
| 5 | Schedule dan publikasi | Memakai draft dan akun |
| 6 | Analytics | Memerlukan data terbit yang nyata |
| 7 | Dashboard | Ringkasan semua modul |

Urutan ini berbeda dari urutan navigasi. Dashboard tetap tujuan pertama di sidebar walaupun dibangun terakhir.

Setiap modul diselesaikan utuh sebelum modul berikutnya dimulai. Tidak ada dua modul dalam satu putaran.

## 4. Putaran per modul

| Langkah | Kegiatan |
| --- | --- |
| 1 | Membaca PRD, architecture, design, dan todo untuk modul tersebut |
| 2 | Menyalin atau memindahkan kode sumber yang relevan |
| 3 | Menyesuaikan token, komponen, ikon, dan bahasa Inggris |
| 4 | Melengkapi keadaan kosong, memuat, galat, dan terisi |
| 5 | Memeriksa tampilan di 375, 768, 1280, dan 1440 piksel |
| 6 | Memoles tampilan dengan impeccable |
| 7 | Menjalankan type check, lint, dan build |
| 8 | Menyerahkan modul untuk audit |
| 9 | Memperbaiki bila putusan bukan sesuai |
| 10 | Mengintegrasikan backend modul dan menjalankan test |
| 11 | Memperbarui architecture, design, dan todo |
| 12 | Melakukan commit per fitur |

## 5. Integrasi backend per modul

| Langkah | Kegiatan |
| --- | --- |
| 1 | Membaca kontrak API di architecture dan kode sumber backend |
| 2 | Menulis test Pest yang gagal untuk perilaku yang diminta |
| 3 | Menulis kode minimal sampai test lulus |
| 4 | Menjalankan test modul |
| 5 | Menjalankan Pint |
| 6 | Memperbarui architecture dan todo |
| 7 | Melakukan commit per fitur |

Aturan integrasi:

- Kode backend diambil dari repo sumber yang sudah teruji, bukan ditulis ulang tanpa alasan.
- Perubahan perilaku wajib disertai test baru.
- Test yang sudah ada tidak boleh dihapus tanpa persetujuan.
- Frontend pada tahap prototipe tidak boleh memanggil backend.

## 6. Audit

Alamat audit memakai satu aplikasi di port 8010. Port 8000 dipakai proyek lain di mesin pengembangan.

| Modul | Alamat |
| --- | --- |
| Fondasi | Semua rute |
| Content | /simedia/content |
| Create | /simedia/content/create |
| Accounts | /simedia/accounts dan alur onboarding |
| Schedule | /simedia/schedule |
| Analytics | /simedia/analytics |
| Dashboard | /simedia/home |

| Kriteria audit | Ketentuan |
| --- | --- |
| Rute | Terbuka tanpa galat |
| Navigasi | Keadaan aktif sesuai halaman |
| Keadaan data | Empat keadaan terlihat |
| Ukuran layar | 375, 768, 1280, dan 1440 piksel tanpa tumpang tindih |
| Papan ketik | Fokus terlihat, urutan masuk akal, dialog bisa ditutup |
| Label | Input berlabel, tombol ikon bernama |
| Kontras | Terang dan gelap cukup |
| Komponen | Hanya shadcn dan komposisi simedia |
| Ikon | Hanya Phosphor |
| Token | Warna, radius, dan jarak memakai token |
| Bahasa | Seluruh teks antarmuka bahasa Inggris |
| Mutu | Type check, lint, dan build lulus |

| Putusan | Tindakan |
| --- | --- |
| Sesuai | Perbarui dokumen lalu commit |
| Sebagian sesuai | Perbaiki kekurangan lalu audit ulang |
| Tidak sesuai | Kerjakan ulang modul lalu audit ulang |

## 7. Dokumen setelah audit

| Dokumen | Boleh diubah oleh | Syarat |
| --- | --- | --- |
| architecture.md | Claude | Setelah putusan sesuai |
| design.md | Claude | Setelah putusan sesuai |
| todo.md | Claude | Setelah putusan sesuai |
| PRD.md | Product Owner | Persetujuan Product Owner |
| workflow.md | Product Owner | Persetujuan Product Owner |
| skill.md | Product Owner | Persetujuan Product Owner |
| README.md | Product Owner | Persetujuan Product Owner |
| AGENTS.md | Product Owner | Persetujuan Product Owner |

## 8. Commit

| Aturan | Ketentuan |
| --- | --- |
| Satuan | Satu fitur satu commit |
| Syarat backend | Test fitur lulus |
| Syarat frontend | Audit sesuai dan dokumen diperbarui |
| Dokumen | Setiap commit memperbarui dokumen terkait |
| Pesan | `type(scope): subject` dalam bahasa Indonesia |
| Panjang header | Maksimal 72 karakter |
| Bahasa | Judul dan isi bahasa Indonesia; tipe dan scope memakai istilah standar |
| Larangan | Tanpa emoji, tanpa `wip`, tanpa `update` tanpa keterangan |
| Amend, rebase, paksa dorong | Hanya dengan persetujuan Product Owner |
| Rahasia | Tidak boleh masuk commit |

| Tipe | Dipakai untuk |
| --- | --- |
| feat | Fitur baru |
| fix | Perbaikan |
| docs | Hanya dokumentasi |
| refactor | Perubahan struktur tanpa ubah perilaku |
| test | Test backend |
| perf | Kinerja |
| build | Build dan dependency |
| ci | Integrasi berkelanjutan |
| chore | Pekerjaan kecil |
| style | Format saja |
| revert | Membatalkan commit |

## 9. Tag

| Aturan | Ketentuan |
| --- | --- |
| Bentuk | `vMAJOR.MINOR.PATCH` |
| Prarilis | `v1.0.0-alpha`, `v1.0.0-beta.1`, `v1.0.0-rc.1` |
| Jenis | Tag beranotasi, bukan tag ringan |
| Waktu | Setelah audit, test, dan persetujuan |
| Pesan | `vX.Y.Z - ringkasan rilis` |
| Larangan | Tidak boleh memindahkan atau menghapus tag yang sudah terbit |

## 10. Laporan

Setiap laporan modul memuat:

| Bagian | Isi |
| --- | --- |
| Status | Selesai, berjalan, atau terhambat |
| Perubahan | Berkas dan tujuannya |
| Bukti | Perintah dan hasilnya |
| Audit | Alamat yang bisa dibuka Product Owner |
| Dokumen | Dokumen yang diperbarui |
| Hambatan | Keputusan yang dibutuhkan |
| Berikutnya | Satu langkah berikutnya |

## 11. Lingkungan pengembangan

| Hal | Nilai |
| --- | --- |
| PHP | 8.4 dari Herd |
| Node | 26 |
| PostgreSQL | 18 lewat docker compose |
| Cache | 8 lewat docker compose |
| Aplikasi | 127.0.0.1:8010 |
| Aset | Vite dev server, dimuat lewat aplikasi |
| Media publik | Terowongan bernama, HTTPS |

| Proses | Perintah |
| --- | --- |
| Layanan | `docker compose --env-file compose.env up -d` |
| Aplikasi | `php artisan serve --host=127.0.0.1 --port=8010` |
| Aset | `npm run dev` |
| Pekerja antrean | `php artisan queue:work --tries=1 --sleep=2` |
| Penjadwal | `php artisan schedule:work` |

Hanya satu pekerja antrean yang boleh berjalan, agar tidak ada terbit ganda.

## 12. Verifikasi

| Pemeriksaan | Perintah | Hasil yang diharapkan |
| --- | --- | --- |
| Test backend | `php artisan test --compact` | Seluruh test lulus |
| Format backend | `vendor/bin/pint --format agent` | Tidak ada pelanggaran |
| Tipe frontend | `npx tsc --noEmit` | Tidak ada galat |
| Lint frontend | `npx eslint resources/js` | Tidak ada galat |
| Build frontend | `npm run build` | Berhasil |

Jangan pernah mengklaim hasil tanpa keluaran perintah. Catat kegagalan apa adanya. `phpunit.xml` memaksa `APP_ENV=testing`, SQLite `:memory:`, cache array, antrean sync, dan sesi array lewat `<server>`; shell yang menyetel `APP_ENV=local` atau `DB_CONNECTION=pgsql` tidak lagi membuat test memakai database pengembangan.
