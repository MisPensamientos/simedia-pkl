# Deployment: menjaga akun dan sesi tetap hidup

> Runbook operasional. Dibuat atas perintah Product Owner.
> Tujuan: setelah pindah server/hosting, tidak ada akun Instagram yang perlu di-Connect ulang dan
> tidak ada operator yang perlu login ulang ke simedia.

---

## 1. Kenapa ini bisa bekerja

Token Instagram **tidak disimpan simedia**. Token tinggal di Composio; database simedia hanya
menyimpan nomor lokernya.

| Data | Letak | Ikut pindah kalau… |
| --- | --- | --- |
| Token / izin akun Instagram | Composio (per `user_id` + `ca_...`) | selalu, selama koneksi tidak dihapus/dicabut |
| Peta akun → baris (`connected_account_id`, `ig_user_id`, `username`) | tabel `instagram_accounts` | dump database dibawa |
| Identitas pemilik di Composio (`users.composio_user_id`) | tabel `users` | dump database dibawa |
| Sesi login operator ke simedia | tabel `sessions` (`SESSION_DRIVER=database`) | dump dibawa **dan** `APP_KEY` sama |
| API key & auth config Composio | `.env` | dua nilai itu disalin |

Kesimpulan: **dump database adalah artefak utamanya.** Tanpa dump, token masih hidup di Composio
tetapi simedia tidak tahu akun mana yang harus dipakai.

---

## 2. Langkah nol: pastikan database mana yang dipakai

Jangan pernah mem-dump sebelum menjalankan ini:

```bash
php artisan tinker --execute 'echo DB::connection()->getDriverName()." / ".DB::connection()->getDatabaseName().PHP_EOL;'
```

Pastikan hasilnya `pgsql / simedia` sebelum menjalankan `pg_dump`.

## 3. Prasyarat: PostgreSQL

Aplikasi simedia memakai **PostgreSQL** (`DB_CONNECTION=pgsql`, container `simedia-postgres` PostgreSQL 18.6 di `127.0.0.1:5432` pada `compose.yaml`). Pastikan server tujuan juga memakai PostgreSQL sehingga dump dapat dipulihkan langsung lewat `pg_dump` → `pg_restore`.

---

## 4. Membuat dump PostgreSQL

Jalankan `pg_dump` **di dalam container**. Client di Windows yang lebih tua menolak
server 18; memakai `pg_dump` bawaan container menghindari masalah versi itu, dan tidak perlu
mengetik password.

```bash
# dump (format custom, terkompresi)
docker exec -t simedia-postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' \
  > "backup/simedia-$(date +%Y%m%d-%H%M).dump"
```

Verifikasi hasilnya tidak kosong dan bisa dibaca:

```bash
ls -l backup/simedia-*.dump
docker exec -i simedia-postgres sh -c 'pg_restore -l' < backup/simedia-YYYYMMDD-HHMM.dump | head -20
```

---

## 5. Memulihkan di server baru

Urutan ini penting. Jangan menjalankan `migrate` sebelum restore selesai.

```bash
# 1) siapkan .env server baru: salin nilai-nilai ini dari .env lama
#    APP_KEY, COMPOSIO_API_KEY, COMPOSIO_AUTH_CONFIG_ID
#    (COMPOSIO_BASE_URL, COMPOSIO_TOOL_VERSION, COMPOSIO_TIMEOUT boleh sama seperti lama)

# 2) PostgreSQL
docker exec -i simedia-postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' \
  < backup/simedia-YYYYMMDD-HHMM.dump

# 3) cek tidak ada migrasi tertunda
php artisan migrate:status | tail -5

# 4) bersihkan cache config
php artisan config:clear
```

### Jangan lakukan di server baru

| Larangan | Akibat |
| --- | --- |
| `php artisan migrate:fresh` | seluruh baris akun + `composio_user_id` hilang; 100 akun jadi yatim dan harus Connect ulang |
| `php artisan key:generate` | `APP_KEY` baru → cookie sesi lama tidak bisa didekripsi, operator login ulang; kolom terenkripsi lain rusak |
| Menghapus auth config (`COMPOSIO_AUTH_CONFIG_ID`) di Composio | semua koneksi yang lahir darinya tidak bisa dipakai lagi |
| Memakai API key dari project Composio lain | koneksi milik project lama tidak terlihat |
| Menjalankan `queue:work` lama tanpa restart | proses masih memegang API key/config lama |

---

## 6. Verifikasi setelah restore

Semua perintah di bawah read-only kecuali `accounts:verify` (yang hanya memperbarui timestamp/status).

```bash
# jumlah baris dan integritas peta
php artisan tinker --execute '
echo "users=".DB::table("users")->count()
   ." null_composio=".DB::table("users")->whereNull("composio_user_id")->count()
   ." accounts=".DB::table("instagram_accounts")->count()
   ." with_ca=".DB::table("instagram_accounts")->whereNotNull("connected_account_id")->count().PHP_EOL;'

# pemeriksaan status ke Composio (tanpa jeda; aman untuk sedikit akun)
php artisan accounts:verify --sleep=0
```

Kriteria lulus:

1. `null_composio = 0` — setiap user punya identitas Composio.
2. `with_ca` sama dengan jumlah akun yang Anda hubungkan sebelum pindah.
3. `accounts:verify` melaporkan `connected` sebanyak jumlah akun itu dan **tidak** keluar dengan kode 1.
4. Buka halaman Accounts di server baru: akun tampil `connected`, bukan `error`.
5. Publish satu konten percobaan ke satu akun.

---

## 7. Kalau dump hilang

Token tetap ada di Composio, tapi peta hilang. Pemulihan **tanpa login ulang** hanya mungkin bila
ketiga syarat ini dipenuhi:

1. `users.composio_user_id` untuk admin baru disetel manual ke nilai lama (contoh: `1`).
2. Ada cara membaca daftar koneksi ACTIVE dari Composio — saat ini belum ada command-nya;
   rencananya `accounts:import` (resolve identitas lewat `INSTAGRAM_GET_USER_INFO`, idempoten).
3. Auth config dan project Composio tetap sama.

Tanpa (1) dan (2), akun akan tampil kosong meski tokennya hidup, dan satu-satunya jalan adalah
Connect ulang.

---

## 8. Checklist ringkas

**Sebelum pindah**

- [ ] Perintah `accounts:verify` lulus di server lama
- [ ] Dump database dibuat dan sudah diuji `pg_restore -l`
- [ ] `APP_KEY`, `COMPOSIO_API_KEY`, `COMPOSIO_AUTH_CONFIG_ID` dicatat di tempat aman
- [ ] Jumlah akun `with_ca` dicatat sebagai pembanding

**Sesudah pindah**

- [ ] Restore selesai sebelum `migrate`
- [ ] `null_composio = 0`
- [ ] `accounts:verify --sleep=0` hijau
- [ ] Halaman Accounts menampilkan akun `connected`
- [ ] Cron `schedule:run` terpasang, `queue:work` berjalan
- [ ] Satu publish percobaan berhasil

---

## 9. Status saat runbook ini ditulis (24 Nov 2026)

Angka ini berguna sebagai pembanding, bukan target.

| Hal | Nilai |
| --- | --- |
| Database aktif | PostgreSQL `simedia` (container `simedia-postgres`, 18.6) |
| Admin | `users.id = 2`, `admin@simedia.web.id` |
| Identitas Composio admin | UUID `78ed0f4b-…` (bukan `1`) |
| Akun di simedia | 17, semuanya punya `connected_account_id` dan berstatus `connected` |
| Status di Composio untuk UUID itu | **17 ACTIVE**, 8 EXPIRED (sisa percobaan) |
| Koneksi warisan id lama (`1`, `2`, `5`, probe) | 122, tidak dipakai simedia |
| `users` tanpa `composio_user_id` | 0 |
