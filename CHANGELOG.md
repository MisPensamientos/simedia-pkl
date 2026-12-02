# Changelog simedia

Seluruh perubahan penting pada **simedia** dicatat di berkas ini dengan format kronologis terbaru lebih dulu.

## [Unreleased] — `feat/manual-template-editor` (2026-12-02)

### Ditambahkan
- **Full-Workspace Manual Template Editor** (`TemplateManualWorkspace`) di `/simedia/templates`:
  - Tata letak studio 3 kolom desktop (`Elements & Layers` | `Canvas 1080px` | `Properties Inspector`) dan 3 tab mobile (`Elements` | `Canvas` | `Properties`).
  - Dukungan mode desain `Shared` dan `Per-slide` (`Cover`, `Content`, `Closing`), switcher rasio `4/5`, `1/1`, `9/16`, `Copy from Cover`, `Safe guides` (termasuk zona aman bawah Reels 9:16), Undo/Redo (`Ctrl+Z`/`Ctrl+Y`), duplikasi (`Ctrl+D`), simpan (`Ctrl+S`), dan konfirmasi perubahan belum disimpan.
  - Empat tata letak awal (*Editorial bottom*, *Floating card*, *Minimal centered*, *Blank canvas*).
- **Upload Logo per Template & Mask Logo**:
  - Endpoint `POST /api/v1/templates/assets` (PNG/WebP/JPEG maks 5 MB, cek MIME nyata & `getimagesize`, menolak SVG) menyimpan aset same-origin ke `/storage/media/templates/assets/` dan mengembalikan `path`, `url`, `width`, `height`.
  - Kontrol logo di inspector: `Replace logo`, `Contain`/`Cover`, `Lock aspect ratio`, preset mask 1-klik (`Original`, `Rounded`, `Circle`), latar belakang + border opsional, dan pratinjau pola kotak-kotak transparan (*checkerboard*).
- **Sistem Layer Dinamis (`layers[]`) & Mode Hibrida**:
  - Mendukung 5 tipe layer: `slot` (`category`, `headline`, `opening`, `handle`, `source`), `logo`, `text`, `shape` (`rectangle`, `circle`, `line`, `stripes`, `wave`), dan `scrim` (gradien overlay).
  - Direct manipulation di `TemplateLayerCanvas`: drag & multi-select (`Shift+click`), magnetic snap guides (tengah kanvas, margin aman, dan antar-layer), 8-handle resize (dengan kunci rasio logo), arrow nudge, urutan z-index, show/hide, lock/unlock, duplicate, dan delete.
  - Mode hibrida aktif penuh: layer logo, teks, shape, dan scrim dapat ditambahkan di atas 9 template default maupun template HTML/AI lama, serta otomatis ter-render pada Preview, Create Wizard, Content Grid, Detail, dan ekspor 1080px (`html-to-image`).
- **AI Vision Multi-Layer & Deteksi Logo Wajib Upload** (`TemplateDesignAnalyzer`, `TemplateBuilderDialog`):
  - AI Vision memecah setiap objek visual dari gambar referensi menjadi layer individual di `layers[]` untuk berbagai arketipe layout redaksi (*split-3-band*, *framed-cutout*, *curved-wave-bottom*, *top-card-bottom-photo*, *bottom-panel*, *floating-card*, *notebook-frame*).
  - Jika logo merek terdeteksi pada referensi, AI menyiapkan slot layer `logo` di posisi & bentuk aslinya (tanpa menulis ulang merek referensi), dan tombol **Save template** serta validasi API (`required_if`) mewajibkan operator mengunggah logo sebelum menyimpan (atau menghapus slot logo).
  - Tombol **Full workspace** pada dialog AI untuk memindahkan draf hasil AI langsung ke studio 3 kolom penuh.
  - `POST /api/v1/templates/refine` mendukung penyempurnaan array `layers[]` maupun `html`/`css` serta menerima gambar referensi opsional agar Vision dapat membandingkan langsung saat refine.
- **Terjemahan dwibahasa `EN`/`ID`** lengkap di `resources/js/lib/i18n/id.ts` untuk seluruh ruang kerja editor template.
- **Test otomatis Pest:** `TemplateManualEditorTest` dan perluasan `TemplateDesignAnalyzerTest` & `TemplateHtmlSanitizerTest` (35 test lulus, 168 assertions).

### Diubah
- **Sanitizer SVG (`TemplateHtmlSanitizer`):** Memperluas tag/atribut aman untuk gelombang SVG (`preserveAspectRatio`, `linearGradient`, `radialGradient`, `stop`, `clipPath`, `stroke-dasharray`).
- **Validasi ukuran layer (`StoreTemplateRequest`):** Mengizinkan lebar/tinggi minimum `0.3 cqw` untuk garis aksen tipis (*hairline*) serta tipe bentuk `stripes` dan `wave`.
- **Kebijakan agen (`AGENTS.md`):** Mengizinkan agen membaca dan memperbarui `.env` lokal untuk konfigurasi pengembangan sambil tetap melarang commit `.env` dan penulisan nilai rahasia ke dokumen, log, atau pesan commit.

### Diperbaiki
- Swatch pemilih warna pada `Background: transparent` di inspector kini menampilkan pola kotak-kotak transparan (*checkerboard*) dengan garis diagonal, bukan kotak hitam `#000000`, serta menetapkan `backgroundColor: 'transparent'` secara eksplisit pada `TemplateLayerCanvas`.
