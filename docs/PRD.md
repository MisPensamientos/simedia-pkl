# PRD simedia

Dokumen ini menjelaskan produk, pengguna, alur, cakupan, dan aturan bisnis simedia.

## 1. Ringkasan produk

simedia membantu satu operator mengubah berita menjadi konten Instagram. Operator memilih berita, menyusun teks dengan bantuan AI, menyiapkan media dan template, menyimpan draf, lalu menjadwalkan atau menerbitkan ke akun Instagram yang terhubung.

Produk ini bukan situs berita publik. Semua layar berada di balik proses masuk.

simedia adalah sistem operasi konten Instagram untuk satu operator: memilih berita, menyusun teks dengan bantuan AI, menyiapkan media dan template, menyimpan draf, lalu menjadwalkan atau menerbitkan ke akun Instagram yang terhubung. Antarmuka berbahasa Inggris.

## 2. Masalah yang diselesaikan

| Masalah | Cara simedia menyelesaikannya |
| --- | --- |
| Menyusun konten Instagram dari berita memakan waktu | Berita, teks AI, media, dan template berada dalam satu alur |
| Teks AI sulit dikendalikan | Setiap versi teks disimpan terpisah dan pengguna memilih sendiri versinya |
| Media dan template tidak konsisten | Katalog template dan kanvas tetap menjaga ukuran, rasio, dan tipografi |
| Terbit ke banyak akun berisiko ganda | Satu konten menghasilkan satu publikasi per akun, dengan status dan riwayat percobaan |
| Hasil terbit kadang tidak pasti | Status dicatat; hasil yang tidak pasti harus direkonsiliasi sebelum tindakan berikutnya |

## 3. Pengguna

| Peran | Keterangan |
| --- | --- |
| Pengguna | Satu-satunya peran manusia. Pemilik konten dan akun |
| Sistem | Menjalankan pembuatan teks, pembuatan gambar, penerbitan, dan rekonsiliasi. Tidak pernah mengambil keputusan produk dan tidak pernah memilih versi teks |

Tidak ada peran admin, peninjau, atau operator lain.

## 4. Alur utama

1. Masuk dengan email dan kata sandi.
2. Membuka Dashboard untuk melihat ringkasan akun, konten, dan publikasi.
3. Membuka Create untuk menyusun konten baru dari berita atau secara manual.
4. Menjalani dialog setup: akun, mode, sumber, dan referensi.
5. Secara opsional membuat versi teks AI, memilih versi, dan mengatur ukuran teks.
6. Menyelesaikan wizard tiga langkah: media, detail, publikasi.
7. Menyimpan sebagai Content draft, menerbitkan sekarang, atau menjadwalkan.
8. Menempatkan dan mengubah jadwal draf di halaman Schedule.
9. Sistem mencatat status publikasi; hasil tampil di riwayat.

## 5. Modul

| Modul | Tujuan | Isi |
| --- | --- | --- |
| Dashboard | Memberi ringkasan keadaan | Jumlah akun, konten, publikasi, komposisi konten, aktivitas empat belas hari, terbit terbaru |
| Content | Mengelola konten | Daftar kartu, filter akun/platform/rentang, paginasi, detail, pratinjau |
| Create | Menyusun konten baru | Dialog setup dan wizard tiga langkah; alur beku setelah disetujui |
| Schedule | Mengatur dan memantau terbit | Kalender minggu, bulan, dan daftar; tambah draf, ubah jam, batal, status publikasi |
| Accounts | Mengelola akun tujuan | Lima platform; hanya Instagram yang bisa dihubungkan |
| Analytics | Menampilkan hasil terbit | Ringkasan akun dan periode, daftar pos terbit, detail pos |

Urutan tampil di navigasi mengikuti tabel di atas. Urutan pembangunan berbeda dan diatur di `workflow.md`.

## 6. Platform

| Platform | Tahap ini | Keterangan |
| --- | --- | --- |
| Instagram | Terhubung dan menerbitkan | Satu-satunya platform yang bisa menerbitkan dan memberi metrik |
| TikTok | Read only | Tampil di Accounts sebagai label; tidak bisa dipilih untuk terbit |
| X | Read only | Sama |
| Threads | Read only | Sama |
| Facebook | Read only | Sama |

## 7. Aturan konten

| Aturan | Isi |
| --- | --- |
| Status konten | Hanya Content draft dan Published |
| Konten Published | Final; tidak bisa diubah atau dihapus |
| Konten draft | Bisa diubah dan dihapus selama tidak punya publikasi aktif |
| Publikasi gagal | Tidak mengunci draft; draft tetap bisa diubah |
| Versi teks | Versi pengguna dan versi AI disimpan terpisah |
| Versi AI | Tidak pernah menggantikan versi pengguna secara diam-diam |
| Regenerasi | Membuat kandidat baru, bukan menimpa versi lama |
| Pemilihan versi | Hanya pengguna yang memilih versi aktif; sistem tidak pernah memilih |
| Batas teks | Tidak ada batas karakter untuk CTA; kategori maksimal 24 karakter |
| Ukuran teks | Lima kontrol: judul cover, teks pembuka, judul poin, penjelasan, CTA. Rentang 1 sampai 100 persen |
| Perataan teks | Paragraf isi template rata kanan kiri; judul, tag, CTA, dan handle rata kiri |
| Kanvas template | Lebar 1080 piksel; rasio 4:5 dan 1:1; tidak mengikuti tema gelap aplikasi |

## 8. Aturan media

| Aturan | Isi |
| --- | --- |
| Media publik | Harus bisa diakses lewat HTTPS publik sebelum terbit |
| Gambar berita | Diunduh ke penyimpanan simedia; menaut langsung ke server penerbit dilarang |
| Atribusi | Sumber berita wajib tampil di antarmuka dan di caption |
| Jumlah gambar | Satu gambar untuk cover; gambar berikutnya menjadi slide sesuai urutan |
| Gambar AI | Hanya dipakai sebagai media atau latar slide; teks tetap dirender template |
| Thumbnail | Dibuat di samping berkas asli; berkas asli tidak diubah |

## 9. Aturan publikasi

| Status | Arti | Tindakan yang boleh |
| --- | --- | --- |
| Menunggu | Sudah dijadwalkan, belum dikirim | Batalkan |
| Mengirim | Sedang dikirim ke platform | Tidak ada; menunggu hasil |
| Terbit | Berhasil terbit | Tidak ada; tidak pernah diulang |
| Gagal | Pengiriman gagal | Ulangi pada akun yang sama |
| Tidak pasti | Hasil belum diketahui | Rekonsiliasi wajib sebelum tindakan lain |
| Dibatalkan | Dibatalkan sebelum dikirim | Tidak ada |

Aturan tambahan:

- Satu konten menghasilkan satu publikasi per akun.
- Pengulangan hanya menyasar akun yang gagal.
- Pengiriman yang menggantung lebih dari lima menit ditandai tidak pasti.
- Hanya pengguna yang memilih waktu terbit; sistem tidak pernah memilih waktu.
- Zona waktu tampilan adalah WITA; penyimpanan dalam UTC.

## 10. Aturan akun

| Aturan | Isi |
| --- | --- |
| Kepemilikan | Akun dimiliki oleh pengguna yang menghubungkannya |
| Isolasi | Data akun pengguna lain tidak boleh terlihat |
| Kemampuan | Kemampuan yang tidak tersedia dilaporkan tidak tersedia, bukan dikarang |
| Hubungkan | Hanya Instagram yang bisa dihubungkan pada tahap ini |
| Verifikasi | Status verifikasi mencerminkan keadaan platform yang sebenarnya |

## 11. Aturan Analytics

| Aturan | Isi |
| --- | --- |
| Sumber | Metrik Instagram lewat Composio |
| Kunci | Menggunakan identitas pos Instagram yang sudah tersimpan saat terbit |
| Ketersediaan | Metrik yang tidak tersedia ditandai tidak tersedia, bukan nol dan bukan dikosongkan |
| Larangan | Tidak boleh menampilkan angka, kemampuan, atau status yang tidak nyata |
| Platform lain | Tidak memberi metrik pada tahap ini |

## 12. Kebutuhan non fungsional

| Hal | Ketentuan |
| --- | --- |
| Bahasa antarmuka | Bahasa Inggris, termasuk tombol, pesan galat, status, dan judul halaman |
| Bahasa dokumen | Indonesia sederhana |
| Bahasa pesan API | Bahasa Inggris |
| Aksesibilitas | Fokus terlihat, label input terhubung, tombol ikon punya nama, kontras teks normal minimal 4,5 banding 1, target sentuh minimal 44 piksel |
| Tema | Terang dan gelap; pilihan pengguna diingat dan diterapkan sebelum tampilan pertama |
| Ukuran layar | 375, 768, 1280, dan 1440 piksel |
| Keadaan data | Kosong, memuat, galat, dan terisi wajib ada pada setiap komponen data |
| Kinerja | Paginasi wajib; batas per halaman ditentukan di `architecture.md` |
| Cache | Cache baca boleh gagal; kegagalan cache tidak boleh mengubah data |

## 13. Cakupan tahap ini

| Termasuk | Tidak termasuk |
| --- | --- |
| Masuk dan sesi | Peran admin dan alur peninjauan |
| Dashboard | Situs publik dan SEO |
| Content dan Create | Template CRUD dan panel Template |
| Reels dari satu video dengan cover template | Story |
| Accounts dengan lima platform | Koneksi akun selain Instagram |
| Schedule dan publikasi lengkap | Terbit otomatis tanpa memilih waktu |
| Analytics dari Instagram | Metrik dari platform lain |
| Bahasa Inggris di antarmuka | Pelanggan, komentar, pembayaran, pemberitahuan |

## 14. Rencana tahap berikutnya

| Rencana | Keadaan |
| --- | --- |
| Koneksi TikTok, X, Threads, Facebook, YouTube | Belum dirancang; butuh tool dan izin per platform |
| Metrik dari platform selain Instagram | Belum dirancang |
| Story | Dikecualikan; butuh keputusan baru |
| Analisis berita mendalam | Belum dirancang |

Rencana di tabel ini bukan fitur tersedia dan tidak boleh dipakai sebagai janji.

## 15. Kriteria selesai tahap ini

| Kriteria | Bukti |
| --- | --- |
| Perilaku backend | Seluruh test backend lulus |
| Perilaku frontend | Type check, lint, dan build lulus |
| Tampilan | Setiap modul lulus audit Product Owner |
| Dokumentasi | Dokumen diperbarui setelah audit dan sebelum commit |
| Integrasi | Frontend memakai API nyata; alur ujung ke ujung lulus |
