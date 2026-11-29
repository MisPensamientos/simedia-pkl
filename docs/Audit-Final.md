# Audit Codebase & Rencana Refactoring — simedia

> **Mode:** Audit-First, Edit-Later (Zero Behavior Change)
> **Tanggal Audit:** 2026-11-30
> **Stack:** Laravel 12 (PHP 8.4) + Inertia v3 + React 19 + TypeScript 7 (`tsc`) / TypeScript 6 (`typescript-eslint`) + Tailwind CSS v4 + Vite 8 + Pest + Pint

---

## 1. Cakupan Audit & Ringkasan Eksekutif

### Struktur & Cakupan Project
- **Total file sumber yang dipetakan:** `194` file PHP di `app/`, `168` file TypeScript/React di `resources/js/`, dan `134` file test di `tests/` (folder noise `vendor/`, `node_modules/`, `public/build/`, dan aset biner diabaikan).
- **Area yang diaudit mendalam:**
  - **Backend inti:** `routes/web.php`, `routes/api.php`, `routes/console.php`, `app/Jobs/GenerateContentBatchJob.php`, `app/Jobs/GenerateImageBatchJob.php`, `app/Http/Controllers/Api/V1/ContentController.php`, `app/Http/Controllers/Simedia/{BatchController,SentimentController}.php`, `app/Services/Publishing/InstagramPublisher.php`, `app/Services/Content/{ContentCopyPrompt,GeneratedCopyNormalizer}.php`, `app/Services/Instagram/{PostRefresher,PostClassifier,PostImageStore,PostVideoStore}.php`.
  - **Frontend inti:** `resources/js/components/simedia/wizard/{CreateWizard,TemplateSlide,DetailStep,PublicationStep}.tsx`, `resources/js/components/simedia/create/{CreateFlow,CreateSetupDialog,CreatePickDialog}.tsx`, `resources/js/lib/{http,wizard,draft-export,slide-snapshot,reference-refresh,custom-template-render}.ts`, `resources/js/pages/{batch,sentiment,accounts,schedule}.tsx`.
- **Batasan cakupan (belum dibaca baris-per-baris):** `app/Services/Composio/InstagramAccountLifecycleService.php` (649 baris), `app/Services/ImageGeneration/GoogleImageScraper.php` (639 baris), `app/Services/News/{NewsSourceNormalizer,NewsRefresher,NewsFetcher}.php`, `resources/js/components/simedia/schedule/ScheduleCalendar.tsx` (769 baris), dan `resources/js/components/simedia/wizard/MediaCropScreen.tsx` (658 baris) telah dipetakan sebagai hotspot ukuran namun belum diaudit per baris.

### Ringkasan Kesehatan Kode
1. **Arsitektur dasar & test coverage kuat:** Pemisahan API V1, FormRequest, API Resource, Job Queue (`publish`, `default`, `batch`), dan 134 file test Pest memberi fondasi aman untuk refactoring bertahap.
2. **Penumpukan "God Files" di jalur inti Create/Wizard & Batch:** 3 komponen React utama melebihi 1.100 baris (`CreateWizard.tsx`, `TemplateSlide.tsx`, `CreateFlow.tsx`) dan 7 file PHP melebihi 500 baris (terbesar `GenerateContentBatchJob.php` 717 baris), sehingga perubahan kecil berisiko menimbulkan efek samping lintas concern.
3. **Duplikasi logika nyata (DRY) di backend dan frontend:** Alur generate gambar slide dan normalisasi hashtag diduplikasi antara `GenerateContentBatchJob` vs `GenerateImageBatchJob`/`GeneratedCopyNormalizer`, sementara helper HTTP `apiRequest` diulang di beberapa halaman padahal `resources/js/lib/http.ts` sudah menyediakan `apiJson()`.
4. **Dead code pasca-konsolidasi fitur (YAGNI):** Setelah `/simedia/batch` dan `/simedia/sentiment` di-redirect di `routes/web.php`, tersisa **1.178 baris** kode halaman + controller tidak terpakai (`batch.tsx`, `sentiment.tsx`, `BatchController.php`, `SentimentController.php`) yang masih ikut ter-bundle oleh Vite.

### Estimasi Risiko Refactoring
- **Tingkat Risiko:** **Sedang**
- **Alasan:** Logika bisnis inti (AI copy/image generation, multi-draft wizard, canvas snapshot export, dan Instagram publishing) memiliki banyak kontrak data antar-layer PHP ↔ TypeScript, namun sebagian besar sudah terlindungi oleh Pest test, TypeScript strict (`tsc --noEmit`), dan ESLint. Risiko tetap terkendali selama refactoring dilakukan per task kecil dengan verifikasi test di tiap tahap.

---

## 2. Daftar Temuan & Rekomendasi

### Prioritas Tinggi

#### H1 — Duplikasi Pipeline Generate Gambar Slide & Normalisasi Hashtag
- **Lokasi:**
  - `app/Jobs/GenerateContentBatchJob.php` · `drawCarouselSlides` (baris `314–480`), `tags` & `normalizeTags` (baris `609–685`)
  - `app/Jobs/GenerateImageBatchJob.php` · `handle` (baris `148–246`)
  - `app/Services/Content/GeneratedCopyNormalizer.php` · `normalizeHashtags` & `recoverHashtags` (baris `175–287`)
- **Prinsip:** DRY, SRP
- **Masalah & Dampak:** `GenerateContentBatchJob` mengulang hampir seluruh logika pemanggilan `GoogleImageQueryBuilder`, `GoogleImageScraper::fetch`, `ImagePromptBuilder`, `ImagePromptGuard`, `ImageBatchRateLimiter`, dan `GeneratedImageStore` yang sudah ada di `GenerateImageBatchJob`. Demikian juga logika parsing + recovery hashtag ditulis ulang dari `GeneratedCopyNormalizer` dengan sedikit perbedaan batas panjang (`32` karakter di batch vs `40` di normalizer). Setiap bugfix di satu tempat tidak otomatis berlaku di tempat lain.
- **Rekomendasi:**
  1. Ekstrak service `App\Services\ImageGeneration\SlideVisualResolver` (untuk mengambil/menggambar 1 slide baik via Google Images maupun Cloudflare AI) dan pakai di kedua job.
  2. Gunakan `GeneratedCopyNormalizer` langsung di `GenerateContentBatchJob::generateAndValidateItemCopy()` untuk normalisasi & recovery hashtag.

#### H2 — "God Components" di Jalur Create & Wizard Editor (> 1.100 Baris per File)
- **Lokasi:**
  - `resources/js/components/simedia/wizard/CreateWizard.tsx` (baris `1–1130`)
  - `resources/js/components/simedia/wizard/TemplateSlide.tsx` (baris `1–1110`)
  - `resources/js/components/simedia/create/CreateFlow.tsx` (baris `1–1103`)
- **Prinsip:** SoC / SRP, KISS
- **Masalah & Dampak:**
  - `CreateFlow.tsx` mencampur 4 stage UI (`setup`, `ai-process`, `batch-process`, `wizard`), 18+ state React, polling batch, `apiRequest`, sinkronisasi background pill, serta persistensi & export media.
  - `CreateWizard.tsx` mencampur manajemen multi-draft switcher, mutasi slide/media/caption/slot, validasi step, dialog konfirmasi tutup 3 opsi, dan submit save/publish/schedule.
  - `TemplateSlide.tsx` mencampur 5 renderer layout (`custom-overlay`, custom frame, `InstaDeckCard`, `ClosingPanel`, `narvia-default`), pointer drag/snap/resize, pengukuran auto-fit font, dan kontrol video.
- **Rekomendasi:**
  - Pecah `CreateFlow.tsx`: ekstrak `useBatchRun()` (polling & retry batch) dan `persistWizardDraft()` ke modul utilitas/hook terpisah.
  - Pecah `TemplateSlide.tsx`: pindahkan sub-komponen layout built-in (`InstaDeckCard`, `ClosingPanel`, `Footer`, `Tag`) ke `resources/js/components/simedia/wizard/layouts/` dan ekstrak pointer drag/resize ke hook `useTemplateSlotDrag()`.
  - Pecah `CreateWizard.tsx`: ekstrak multi-draft state management ke hook `useWizardMultiDraft()`.

#### H3 — `GenerateContentBatchJob` Mencampur Terlalu Banyak Tanggung Jawab (717 Baris)
- **Lokasi:** `app/Jobs/GenerateContentBatchJob.php` · seluruh class (baris `36–717`)
- **Prinsip:** SRP, SoC
- **Masalah & Dampak:** Satu Job class menangani orkestrasi batch, pemanggilan LLM + repair loop, validasi CTA, sanitasi caption, normalisasi hashtag, scraping Google Images, generasi Cloudflare AI, encoding JPEG via GD (`encodeJpeg`), transaksi DB pembuatan `Content`/`ContentVersion`/`ContentTarget`, serta resolusi domain `resolveReferenceSource`. Sangat sulit diuji secara unit terpisah.
- **Rekomendasi:** Pertahankan `GenerateContentBatchJob` sebagai orkestrator tipis (loop item + update status batch), dan delegasikan pembuatan teks ke `BatchItemCopyGenerator` serta visual ke `SlideVisualResolver` (dari H1).

---

### Prioritas Sedang

#### M1 — Dead Code Halaman & Controller Pasca-Redirect (1.178 Baris)
- **Lokasi:**
  - `routes/web.php` · baris `29` (`/batch` → redirect) & `31` (`/sentiment` → redirect)
  - `app/Http/Controllers/Simedia/BatchController.php` (baris `1–87`)
  - `app/Http/Controllers/Simedia/SentimentController.php` (baris `1–50`)
  - `resources/js/pages/batch.tsx` (baris `1–816`)
  - `resources/js/pages/sentiment.tsx` (baris `1–225`)
- **Prinsip:** YAGNI
- **Masalah & Dampak:** Kedua halaman Inertia dan controller web tersebut tidak lagi dapat diakses melalui rute mana pun, namun tetap ikut di-compile ke bundle produksi Vite (`batch-*.js` ~28 kB, `sentiment-*.js` ~36 kB) dan sering memicu kebingungan saat mencari simbol (mis. duplikat pemakaian `refreshReferenceFeed`, `TemplateSlide`, dan `cover_category ?? 'NEWS'`).
- **Rekomendasi:** Hapus `BatchController.php`, `SentimentController.php`, `resources/js/pages/batch.tsx`, dan `resources/js/pages/sentiment.tsx` *(setelah verifikasi bahwa tidak ada test fitur yang secara langsung memanggil controller tersebut; tetap pertahankan `Api\V1\ContentBatchController` dan `Api\V1\SentimentController` yang masih aktif di `routes/api.php`)*.

#### M2 — Duplikasi Helper HTTP `apiRequest` di Frontend
- **Lokasi:**
  - `resources/js/lib/http.ts` · `apiJson` (baris `22–49`)
  - `resources/js/components/simedia/create/CreateFlow.tsx` · `apiRequest` (baris `78–99`)
  - `resources/js/pages/accounts.tsx` · `apiRequest` (baris `43–60`)
  - `resources/js/pages/schedule.tsx` · `apiRequest` (baris `42–58`)
- **Prinsip:** DRY
- **Masalah & Dampak:** Logika `fetch` + `apiHeaders()` + parsing JSON error Laravel (`errors` → `message` → fallback HTTP status) ditulis berulang di 3+ file terpisah, padahal `lib/http.ts` sudah menjadi satu sumber kebenaran untuk komunikasi API.
- **Rekomendasi:** Tambahkan helper `apiRequestRaw<T>()` (atau gunakan `apiJson<T>()` yang sudah ada) di `resources/js/lib/http.ts` lalu hapus definisi lokal `apiRequest` di `CreateFlow.tsx`, `accounts.tsx`, dan `schedule.tsx`.

#### M3 — `ContentController` API Terlalu Gemuk (488 Baris)
- **Lokasi:** `app/Http/Controllers/Api/V1/ContentController.php` · baris `31–488`
- **Prinsip:** SoC / SRP
- **Masalah & Dampak:** Satu controller menampung 9 endpoint (`store`, `updateRenderedMedia`, `update`, `destroy`, `destroyMany`, `publish`, `schedule`, `selectVersion`, dll.) lengkap dengan logika transaksi DB, `versionPayload()`, `normalizeEmptySlots()`, dan sinkronisasi target.
- **Rekomendasi:** Ekstrak `ContentVersionBuilder` (menangani `versionPayload` & `normalizeEmptySlots`) dan `SaveContentDraftAction` (transaksi `store` & `update`), sehingga controller fokus pada HTTP boundary, otorisasi, dan response formatting.

#### M4 — `SentimentPostScraper` Menangani 4 Provider dalam 1 Class (656 Baris)
- **Lokasi:** `app/Services/Sentiment/SentimentPostScraper.php` · baris `1–656`
- **Prinsip:** SRP, KISS
- **Masalah & Dampak:** Satu class menangani scraping Instagram Apify, TikTok oEmbed, yt-dlp video/carousel, ekstraksi artikel HTML generik, dan fallback media dalam metode-metode panjang bercabang.
- **Rekomendasi:** Pecah menjadi strategi terpisah per sumber (`InstagramApifyScraper`, `TikTokOEmbedScraper`, `YtDlpPostScraper`, `GenericArticleScraper`) yang dipanggil oleh fasad tipis `SentimentPostScraper`.

---

### Prioritas Rendah

#### L1 — Magic Strings & Inkonsistensi Default Kategori (`'BERITA'` vs `'NEWS'`)
- **Lokasi:**
  - `'BERITA'` tersebar di: `resources/js/components/simedia/content/ContentPreview.tsx:102`, `DetailStep.tsx:243,303`, `PublicationStep.tsx:190`, `TemplateSlide.tsx:598`, `draft-export.ts:181,233`, `TemplateBuilderDialog.tsx:378`, `pages/templates.tsx:43`
  - `'NEWS'` di: `app/Jobs/GenerateContentBatchJob.php:544`, `resources/js/pages/batch.tsx:94`
- **Prinsip:** Naming, Magic Values & Configuration
- **Masalah & Dampak:** Nilai fallback kategori di-hardcode di banyak file dengan bahasa yang tidak konsisten (`'BERITA'` di frontend vs `'NEWS'` di backend batch).
- **Rekomendasi:** Definisikan satu konstanta `DEFAULT_COVER_CATEGORY = 'BERITA'` di `resources/js/lib/wizard.ts` (dan konstanta PHP di `ContentCopyPrompt` atau `GenerateContentBatchJob`), lalu pakai di seluruh pemanggil.

#### L2 — Magic Numbers pada Timeout & Polling Interval
- **Lokasi:**
  - `resources/js/lib/reference-refresh.ts` · baris `75` (`120_000`) & baris `79` (`1_500`)
  - `app/Services/Publishing/InstagramPublisher.php` · baris `80` (`maxWaitSeconds: $isReel ? 300 : 90`)
  - `app/Jobs/GenerateContentBatchJob.php` · baris `397` (`$wait <= 65 && $attempts < 3`)
- **Prinsip:** Magic Values & Configuration
- **Masalah & Dampak:** Ambang waktu timeout dan retry tertulis langsung sebagai angka literal di tengah fungsi sehingga sulit dibaca dan disesuaikan per environment.
- **Rekomendasi:** Angkat ke konstanta bernama (`REFRESH_TIMEOUT_MS`, `REFRESH_POLL_INTERVAL_MS`, `REEL_PUBLISH_WAIT_SECONDS`, `IMAGE_PUBLISH_WAIT_SECONDS`, `MAX_RATE_LIMIT_WAIT_SECONDS`).

#### L3 — Penamaan Legacy `narvia` Masih Tercampur dengan `simedia`
- **Lokasi:** `resources/js/types/narvia-types.ts`, `NarviaTemplate`, komentar `narvia-v1` di `ContentController.php:103` dan `InstagramPublisher.php:21`
- **Prinsip:** Naming Consistency
- **Masalah & Dampak:** Tidak mengganggu fungsionalitas, tetapi membingungkan kontributor baru karena dua nama produk berbeda dipakai bersamaan.
- **Rekomendasi:** Opsional (prioritas paling akhir) — buat alias/rename bertahap hanya jika tim sepakat, dengan tetap mempertahankan nilai kontrak API `'narvia-default'` agar data lama tidak rusak.

---

## 3. Contoh Refactoring ("Sebelum" vs "Sesudah")

### Contoh 1 (M2 — DRY): Menyatukan `apiRequest` Frontend ke `lib/http.ts`

**Sebelum (`resources/js/components/simedia/create/CreateFlow.tsx:78–99`, juga diulang di `accounts.tsx:43` & `schedule.tsx:42`):**
```ts
const apiRequest = async <T,>(method: string, url: string, body?: unknown): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(),
    ...(body !== undefined ? { body: JSON.stringify(body) } : {})
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as {
      message?: string
      errors?: Record<string, string[]>
    } | null

    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `The request could not be completed (HTTP ${response.status}).`
    )
  }

  return (await response.json()) as T
}
```

**Sesudah (`resources/js/lib/http.ts` dipakai bersama oleh `CreateFlow`, `accounts`, `schedule`):**
```ts
// resources/js/lib/http.ts
export const apiRequest = async <T = unknown>(
  method: string,
  url: string,
  body?: unknown,
  fallbackError = 'The request could not be completed'
): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(body !== undefined),
    ...(body !== undefined ? { body: JSON.stringify(body) } : {})
  })

  const payload = (await response.json().catch(() => null)) as {
    message?: string
    errors?: Record<string, string[]>
  } | null

  if (!response.ok) {
    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `${fallbackError} (HTTP ${response.status}).`
    )
  }

  return payload as T
}
```
- **Keunggulan:** Menghapus 3 duplikat fungsi identik, menyamakan penanganan `Content-Type` ketika `body === undefined`, dan memastikan pesan validasi Laravel selalu diekstrak seragam.
- **Edge case dijaga:** Mempertahankan bentuk return penuh (`{ data: ... }` bukan unwrap `data`) untuk pemanggil `apiRequest` yang mengharapkan wrapper `data`, sedangkan `apiJson` tetap mengembalikan `payload?.data` tanpa perubahan kontrak.

---

### Contoh 2 (H1 — DRY/SRP): Menghapus Duplikasi Normalisasi Hashtag di `GenerateContentBatchJob`

**Sebelum (`app/Jobs/GenerateContentBatchJob.php:609–685` — 77 baris duplikat):**
```php
private function tags(mixed $value, string $caption = '', string $headline = '', string $category = ''): array
{
    // 77 baris parsing string/array, regex recovery dari caption, fallback dari category/headline,
    // lalu deduplikasi & prefix '#' — logika yang sudah ada di GeneratedCopyNormalizer.
}
```

**Sesudah (`app/Jobs/GenerateContentBatchJob.php` mendelegasikan ke `GeneratedCopyNormalizer`):**
```php
$hashtags = app(GeneratedCopyNormalizer::class)->hashtagsFromOutput(
    $output['hashtags'] ?? [],
    $caption,
    $headline,
    $category,
);
```
- **Keunggulan:** Menghapus ~75 baris kode duplikat dari `GenerateContentBatchJob` dan menyatukan aturan hashtag antara single AI dan batch AI di satu class yang mudah diuji secara unit.
- **Edge case dijaga:** Tetap mempertahankan fallback `['#Berita', '#Informasi']` jika output LLM, caption, headline, dan kategori sama-sama tidak menghasilkan token valid.

---

### Contoh 3 (L1 — Magic Values): Menyatukan `DEFAULT_COVER_CATEGORY`

**Sebelum (tersebar di 7 file frontend):**
```tsx
// DetailStep.tsx:243, PublicationStep.tsx:190, draft-export.ts:181, ContentPreview.tsx:102
category={draft.category || 'BERITA'}
```

**Sesudah (`resources/js/lib/wizard.ts`):**
```ts
export const DEFAULT_COVER_CATEGORY = 'BERITA'
```
```tsx
category={draft.category.trim() || DEFAULT_COVER_CATEGORY}
```
- **Keunggulan:** Satu sumber kebenaran jika default label cover berubah, dan otomatis menangani string berisi spasi saja (`"   "`).

---

## 4. Task List Eksekusi (Checklist Terstruktur)

> **Catatan:** Eksekusi dilakukan berurutan satu task per putaran, dengan test & lint lulus di setiap langkah sebelum lanjut ke task berikutnya.

- [x] **T1 — Capture baseline test, lint, typecheck, build & git status**
  - **Target:** Seluruh repo (`tests/`, `resources/js/`, `app/`)
  - **Perubahan:** Tidak ada perubahan kode; jalankan baseline command untuk mencatat kondisi awal (termasuk 1 test string-literal lama `ContentScheduleTest:27` bila belum diselaraskan).
  - **Done Criteria:** Seluruh hasil baseline terdokumentasi jelas dan `git status` bersih / diketahui perubahannya.

- [x] **T2 — Hapus dead code halaman & controller Batch/Sentiment (M1)**
  - **Target:** `app/Http/Controllers/Simedia/{BatchController,SentimentController}.php`, `resources/js/pages/{batch,sentiment}.tsx` (cek juga referensi test di `tests/`)
  - **Perubahan:** Verifikasi seluruh referensi `BatchController`/`SentimentController` (web) & halaman `batch`/`sentiment`, hapus file yang tidak lagi dirutekan tanpa menyentuh `Api\V1\ContentBatchController` dan `Api\V1\SentimentController`.
  - **Done Criteria:** Tidak ada broken import/route; `npm run typecheck`, `npm run build`, dan `php artisan test --compact` lulus; ukuran bundle Vite berkurang.

- [x] **T3 — Konsolidasi helper HTTP frontend `apiRequest` (M2)**
  - **Target:** `resources/js/lib/http.ts`, `resources/js/components/simedia/create/CreateFlow.tsx`, `resources/js/pages/accounts.tsx`, `resources/js/pages/schedule.tsx`
  - **Perubahan:** Tambah `apiRequest` di `lib/http.ts`, ganti implementasi lokal di ketiga file tersebut.
  - **Done Criteria:** Zero duplicate `const apiRequest` di `resources/js/`; `npx eslint`, `npm run typecheck`, dan `npm run build` lulus.

- [x] **T4 — Ekstrak konstanta magic values & default kategori (L1, L2)**
  - **Target:** `resources/js/lib/{wizard,reference-refresh}.ts`, `resources/js/components/simedia/wizard/{DetailStep,PublicationStep,TemplateSlide}.tsx`, `resources/js/components/simedia/content/ContentPreview.tsx`, `resources/js/lib/draft-export.ts`, `app/Services/Publishing/InstagramPublisher.php`
  - **Perubahan:** Ganti literal `'BERITA'`, `120_000`, `1_500`, `300`, `90` dengan konstanta bernama.
  - **Done Criteria:** Semua pemanggil memakai konstanta bersama; `pint`, `eslint`, `typecheck`, `build`, dan `PublicationTest` lulus.

- [x] **T5 — Deduplikasi normalisasi hashtag antara `GenerateContentBatchJob` & `GeneratedCopyNormalizer` (H1a)**
  - **Target:** `app/Services/Content/GeneratedCopyNormalizer.php`, `app/Jobs/GenerateContentBatchJob.php`
  - **Perubahan:** Ekspos method publik `hashtagsFromOutput(...)` pada `GeneratedCopyNormalizer` dan hapus `tags()`/`normalizeTags()` duplikat di `GenerateContentBatchJob`.
  - **Done Criteria:** `GenerateContentBatchJob` berkurang ~75 baris; `pint` dan seluruh test content/batch lulus.

- [x] **T6 — Ekstrak `SlideVisualResolver` untuk deduplikasi Google/AI image drawing (H1b, H3)**
  - **Target:** `app/Services/ImageGeneration/SlideVisualResolver.php` (baru), `app/Jobs/GenerateContentBatchJob.php`, `app/Jobs/GenerateImageBatchJob.php`
  - **Perubahan:** Pindahkan logika resolve 1 slide (Google Images + Cloudflare AI + JPEG encoding) ke `SlideVisualResolver`, panggil dari kedua job tanpa mengubah perilaku fallback/rate-limit.
  - **Done Criteria:** `GenerateContentBatchJob` turun di bawah ~450 baris; `pint` dan test image/batch generation lulus.

- [x] **T7 — Ekstrak `ContentVersionBuilder` dari `ContentController` (M3)**
  - **Target:** `app/Services/Content/ContentVersionBuilder.php` (baru), `app/Http/Controllers/Api/V1/ContentController.php`
  - **Perubahan:** Pindahkan `versionPayload()` dan `normalizeEmptySlots()` ke service tersendiri dan inject ke `ContentController`.
  - **Done Criteria:** `ContentController` lebih tipis; `ContentEndpointTest` dan `ContentUpdateTest` lulus 100%.

- [x] **T8 — Pecah `TemplateSlide.tsx` menjadi layout components terpisah (H2a)**
  - **Target:** `resources/js/components/simedia/wizard/TemplateSlide.tsx`, `resources/js/components/simedia/wizard/layouts/{InstaDeckCard,ClosingPanel,NarviaDefaultLayout}.tsx` (baru)
  - **Perubahan:** Pindahkan 3 renderer layout built-in ke file terpisah tanpa mengubah props atau output DOM/CSS.
  - **Done Criteria:** `TemplateSlide.tsx` turun di bawah ~700 baris; `eslint`, `typecheck`, `build` lulus; tampilan preview & export PNG identik.

- [x] **T9 — Pecah `CreateFlow.tsx` & `CreateWizard.tsx` lewat custom hooks (H2b)**
  - **Target:** `resources/js/components/simedia/create/CreateFlow.tsx`, `resources/js/components/simedia/wizard/CreateWizard.tsx`, `resources/js/hooks/{use-batch-run,use-wizard-multi-draft}.ts` (baru)
  - **Perubahan:** Ekstrak polling/retry batch dari `CreateFlow` dan pengelolaan multi-draft dari `CreateWizard` ke custom hooks.
  - **Done Criteria:** Tidak ada perubahan perilaku pada single AI, multi-account batch, background pill, maupun edit draft; `eslint`, `typecheck`, `build` lulus.

- [ ] **T10 — (Opsional) Pecah `SentimentPostScraper.php` per strategi platform (M4)**
  - **Target:** `app/Services/Sentiment/SentimentPostScraper.php` + strategi scraper terpisah
  - **Perubahan:** Pisahkan jalur Instagram Apify, TikTok oEmbed, yt-dlp, dan Generic HTML ke class strategi masing-masing.
  - **Done Criteria:** Seluruh test `SentimentPostScraperTest`, `SentimentUrlScrapeTest`, dan `ReferenceScrapeTest` lulus 100%.

---

## 5. Strategi & Rencana Test (Verifikasi Zero Behavior Change)

### Baseline Test (Dijalankan di T1 sebelum edit apa pun)
| Jenis | Perintah |
| --- | --- |
| Backend unit & feature | `php artisan test --compact` |
| Backend style | `php vendor/bin/pint --dirty --format agent` |
| Frontend typecheck | `npm run typecheck` |
| Frontend lint | `npx eslint resources/js` |
| Frontend production build | `npm run build` |

### Test per Tahap Refactoring
- **Setelah T2 (Dead code cleanup):** `php artisan test --compact` + `npm run typecheck` + `npm run build` (pastikan redirect `/simedia/batch` & `/simedia/sentiment` tetap lulus).
- **Setelah T3–T4 (HTTP helper & konstanta):** `npx eslint resources/js` + `npm run typecheck` + `npm run build` + `php artisan test --compact tests/Feature/Backend/PublicationTest.php`.
- **Setelah T5–T7 (Backend Services/Jobs/Controller):** `php vendor/bin/pint --dirty --format agent` + `php artisan test --compact tests/Feature/Backend/ContentEndpointTest.php tests/Feature/Backend/ContentUpdateTest.php tests/Feature/Backend/ContentGenerationTest.php tests/Unit/Services/Content/ContentCopyPromptTest.php`.
- **Setelah T8–T9 (Frontend Wizard/Canvas):** `npx eslint resources/js` + `npm run typecheck` + `npm run build` + uji manual singkat di browser untuk preview slide, toggle slot, multi-draft switcher, dan export snapshot.
- **Setelah T10 (Scraper):** `php artisan test --compact tests/Unit/Services/Sentiment/SentimentPostScraperTest.php tests/Feature/Backend/SentimentUrlScrapeTest.php tests/Feature/Backend/ReferenceScrapeTest.php`.

### Skenario & Edge Case Kunci yang Wajib Dijaga
1. **Batch & Single AI Generation:** Fallback hashtag `['#Berita', '#Informasi']`, sanitasi caption tanpa emoji (`• `), fallback foto referensi saat Google Images / Cloudflare AI gagal atau kena rate-limit.
2. **Wizard Editor & Export:** Toggle `Use template`, `Category`, `Headline`, `Opening`, `Handle`, `Show news source` (termasuk slide CTA), serta `Write source in the caption too` independen tetap menghasilkan render PNG/overlay dan payload save yang identik.
3. **Publish & Schedule:** Queue terpisah (`publish` vs `default,batch`), container reuse saat retry, dan fallback `headline` → `title` saat `Cover title` dimatikan tidak pernah gagal 422.
4. **Redirect Routes:** `/simedia/batch` → `/simedia/content?create=1` dan `/simedia/sentiment` → `/simedia/search` tetap berfungsi tanpa 500/404.

### Verifikasi Diff & Regresi Akhir
- Periksa `git status` dan `git diff --stat` setelah setiap task untuk memastikan tidak ada file di luar target task (dan tidak ada file `.env` yang tersentuh).
- Jalankan seluruh suite (`php artisan test --compact`, `npm run typecheck`, `npx eslint resources/js`, `npm run build`) sebelum commit tiap batch refactoring.

---

## 6. Pertanyaan Klarifikasi Sebelum Eksekusi
1. Apakah Anda ingin mulai mengeksekusi dari **T1–T4 (Quick Wins: dead code, HTTP DRY, magic values)** terlebih dahulu, atau langsung termasuk **T5–T9 (ekstraksi Service/Job & pemecahan God Components)**?
2. Untuk **M1 (`batch.tsx` & `sentiment.tsx`)**, apakah Anda konfirmasi kedua halaman legacy tersebut boleh dihapus permanen (karena rutenya sudah di-redirect dan fitur sudah menyatu ke Create & Search)?
3. Apakah **L3 (rename `narvia-types.ts` → `simedia-types.ts`)** ingin dikerjakan atau dibiarkan saja untuk saat ini?
