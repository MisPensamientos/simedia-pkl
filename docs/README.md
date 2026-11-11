# Dokumentasi simedia

Dokumen ini adalah pintu masuk semua dokumentasi simedia. Repo ini adalah tempat backend dan frontend bergabung menjadi satu aplikasi.

Status dokumen: mengikuti kode pada commit `ef7b8ad` (11 November 2026). Status pekerjaan terperinci ada di `todo.md`.

## Urutan baca

| Urutan | Dokumen | Dibaca untuk |
| --- | --- | --- |
| 1 | PRD.md | Memahami produk, pengguna, cakupan, dan aturan bisnis |
| 2 | architecture.md | Memahami struktur repo, stack, data, API, dan frontend |
| 3 | design.md | Memahami tampilan, token, komponen, ikon, dan pola halaman |
| 4 | workflow.md | Memahami peran, tahap kerja, audit, dan aturan commit |
| 5 | skill.md | Memahami batas kerja agen dan standar kode |
| 6 | todo.md | Melihat status pekerjaan |

## Daftar dokumen

| Dokumen | Isi | Kapan diperbarui |
| --- | --- | --- |
| PRD.md | Produk, pengguna, alur, cakupan, aturan bisnis | Hanya dengan persetujuan Product Owner |
| architecture.md | Struktur repo, stack, runtime, modul backend, model data, API, frontend | Setelah modul disetujui |
| design.md | Token warna, tipografi, komponen, ikon, pola halaman, aksesibilitas | Setelah modul antarmuka disetujui |
| workflow.md | Peran, tahap kerja, audit, dokumentasi, commit, lingkungan | Saat proses berubah |
| skill.md | Peran agen, alat, standar frontend dan backend, larangan | Hanya dengan persetujuan Product Owner |
| todo.md | Status pekerjaan per modul dan per tahap | Setelah modul selesai dan setelah audit |
| AGENTS.md | Pintu masuk agen di root repo | Hanya dengan persetujuan Product Owner |

## Struktur repo

```text
simedia/
  app/                  kode backend Laravel
  bootstrap/
  config/
  database/
  routes/               rute API dan rute halaman
  tests/
  resources/
    js/                 React lewat Inertia
      pages/            komponen halaman per rute
      layouts/          shell, sidebar, header, navigasi bawah
      components/       komposisi simedia dan primitif shadcn
      configs/          navigasi, tema, daftar platform, katalog template
      lib/              logika murni
      types/            tipe data
    css/                token Tailwind dan tema
    views/              berkas Blade akar Inertia
  docs/                 dokumen ini
  compose.yaml          layanan pengembangan PostgreSQL dan Redis
  AGENTS.md
  CLAUDE.md
```

Tidak ada folder `actions/`: pemanggil API untuk mutasi berada di `lib/` dan di halaman yang memakainya.

## Aturan dokumen

| Aturan | Penerapan |
| --- | --- |
| Bahasa | Indonesia sederhana, kalimat pendek, tanpa singkatan yang tidak dijelaskan |
| Bentuk | Tabel untuk daftar, checklist untuk status, paragraf pendek untuk penjelasan |
| Rujukan | Tanpa nomor bagian, tanpa kode keputusan, tanpa nama berkas sistem lama |
| Satu istilah | Satu istilah dipakai dengan satu arti di semua dokumen |
| Nama modul | Nama modul dan label antarmuka ditulis dalam bahasa Inggris |
| Fitur rencana | Hanya boleh muncul di tabel rencana pada PRD dan tidak boleh dibaca sebagai fitur tersedia |
| Dokumen baru | Jangan membuat dokumentasi baru; perbarui dokumen yang ada. Pengecualian hanya dengan perintah Product Owner |
| Bukti | Fitur backend yang ditandai selesai harus punya bukti test; fitur frontend memakai bukti audit |
| Selisih | Bila dokumen berbeda dari kode, kode dan test menjadi bukti; selisih dicatat lalu diperbaiki |

## Sumber kebenaran

| Hal | Sumber |
| --- | --- |
| Perilaku produk dan cakupan | PRD.md |
| Struktur teknis dan kontrak API | architecture.md |
| Aturan tampilan | design.md |
| Proses kerja dan audit | workflow.md |
| Batas kerja agen | skill.md |
| Status pekerjaan | todo.md |

Dokumen tidak boleh mengklaim fitur yang belum ada. Fitur yang belum diputuskan tidak ditulis, kecuali masuk tabel rencana di PRD.
