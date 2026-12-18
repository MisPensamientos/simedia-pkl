# Status pekerjaan simedia

Dokumen ini adalah sumber kebenaran status. Setiap baris harus bisa dibuktikan: commit, nama test, atau perintah yang dijalankan.

Keterangan status: `[x]` selesai dengan bukti, `[ ]` belum, `[!]` terhambat menunggu keputusan atau sumber daya, `[-]` di luar cakupan.

Terakhir diperbarui: 2026-12-18.

## 1. Ringkasan

| Hal | Keadaan |
| --- | --- |
| Test | `php artisan test --compact`: **930 lulus**, 5.022 assertion |
| Type check, lint, build | `npm run typecheck`, `npx eslint resources/js`, `npm run build` — bersih |
| Bahasa antarmuka | `en` default dan `id` lewat tombol `ID / EN` di header; tanpa dependensi baru |
| Halaman | Sembilan: Dashboard, Content, Schedule, Batch, Accounts, Analytics, Sentiment, Logs, Templates; Create adalah modal di halaman mana pun |
| Cabang | `main` |
| Tag | `v0.1.0` (lama). Tidak ada tag untuk pekerjaan terbaru |
| Sinkronisasi remote | `main` sama dengan `origin/main` (`87ceb1c`), sudah di-push |
| Worker antrean | **Tidak berjalan** — lihat §6 |
| Penjadwal | **Tidak berjalan** — lihat §6 |

## 2. Aturan yang mengikat

Berlaku untuk semua pekerjaan, termasuk agen.

- Teks UI dwibahasa Inggris (`en`, default) dan Indonesia (`id`) lewat tombol `ID / EN`; pengecualian ini disetujui Product Owner. Komentar kode bahasa Inggris. Dokumen dan commit message bahasa Indonesia.
- Commit memakai Conventional Commits, diakhiri `Co-Authored-By: Claude Code <noreply@anthropic.com>`.
- Hanya primitif shadcn di `resources/js/components/ui`; primitif baru butuh persetujuan Product Owner.
- Hanya ikon Phosphor (`@phosphor-icons/react`).
- Hanya token desain. Tanpa warna mentah, ukuran huruf di luar skala, atau radius sembarang. Pengecualian: kanvas template, yang memang permukaan tetap 1080px dan tidak ikut tema.
- `PRD.md`, `workflow.md`, `skill.md`, `README.md`, `AGENTS.md` hanya boleh diubah Product Owner.
- Jangan membaca, menyalin, atau meng-commit `.env`, `.env.local`, atau sesi API.
- Jangan menghapus test backend.
- TDD: tulis test, lihat gagal, implementasi, lihat lulus. Jangan mengklaim hasil tanpa menjalankan perintahnya.
- Gerbang sebelum commit: `php artisan test --compact`, `npx tsc --noEmit`, `npx eslint resources/js`, `npm run build`, `vendor/bin/pint --dirty --format agent`.

## 3. Modul frontend

| Modul | Status | Catatan |
| --- | --- | --- |
| Dashboard | [x] | Strip perhatian, empat KPI, donut, bar 14 hari, daftar terbit terbaru |
| Content | [x] | Kisi 4:5, tab, paginasi, dialog detail berupa kartu balik dua sisi, aksi hapus |
| Create | [x] | Setup satu dialog berisi satu pertanyaan per layar, pilih referensi, wizard tiga langkah, AI |
| Schedule | [x] | Kalender minggu, bulan, dan daftar; jam ditulis di dalam kartu; dialog tambah draf; test `SchedulePageTest` |
| Accounts | [x] | Tabel desktop & kartu mobile, KPI, dialog detail (`Verify connection`, `Disconnect`/`Connect again`, `Delete account` + hapus sesi Composio `?purge=1`), wizard setup, mirroring avatar lokal |
| Analytics | [x] | Empat KPI, satu grafik gabungan, kisi pos terverifikasi |
| Batch | [x] | Alur 3 langkah, pilih referensi nasional/lokal/Instagram, format & jumlah slide pada `Recent batches`, sticky summary bar mobile/tablet |
| Sentiment | [x] | Tempel URL (`SentimentUrlBar`) untuk scrape post/artikel, kisi riwayat, dialog dua stance `Contra`/`Pro` dengan pipeline AI Create; test `SentimentPageTest`, `SentimentContentTest` |
| Logs | [x] | Konsol log job realtime dengan filter status/level, tombol `Clear` |
| Templates | [x] | Katalog template kustom & default dari database, full-workspace editor manual dinamis (`TemplateManualWorkspace`), upload logo per template (`POST /api/v1/templates/assets`) + mask logo, mode hibrida di atas template default/AI, AI Vision multi-layer + deteksi logo wajib unggah + handoff ke full workspace, bentuk `stripes`/`wave`/`line`, drag & snap guide (`TemplateLayerCanvas`), 16 template regional bawaan; test `TemplateManualEditorTest`, `TemplateDesignAnalyzerTest`, `DefaultTemplateSeederTest` |
| Adaptasi responsif mobile & tablet | [x] | `BottomNav` 5-slot (4 utama + sheet `More`), target sentuh minimal `44×44px` (`--touch-target-min`), adaptasi dialog & kisi di `390px`–`1024px` |
| Terjemahan `ID / EN` | [x] | `LocaleProvider`, kamus `resources/js/lib/i18n/id.ts`, tombol header, shell, semua halaman, dialog, toast, tanggal dan angka; default `en`, persistensi `localStorage` |
| Manajemen user CLI | [x] | Command `users:create`, `users:update`, `users:delete` + proteksi `DatabaseSeeder` nonaktif di `production`; test `CreateUserCommandTest`, `UserManagementCommandsTest` |
| Audit PO per modul | [!] | Menunggu Product Owner, termasuk Sentiment |

### 3a. Create

| Butir | Status | Bukti |
| --- | --- | --- |
| Mode Manual dan Generate with AI | [x] | `CreateModeDialog`; jumlah slide duduk di baris AI dan baru tampil setelah baris itu dipilih |
| Sumber artikel dan Instagram | [x] | `CreateSourceDialog`, dua baris saja; cakupan nasional/lokal pindah ke tahap referensi |
| Setup satu dialog, satu pertanyaan per layar | [x] | `CreateSetupDialog`; `account`, `how`, `reference` berbagi satu cangkang, indikator langkah memakai milik wizard; Manual memendekkan jalur jadi dua langkah; test `create page opens one setup screen before the wizard`, `the setup asks one question per screen and advances with next`, `manual shrinks the setup to two steps and starts from the how step` |
| Pilih referensi berbentuk kartu feed | [x] | `CreatePickDialog`; strip gulir horizontal di desktop, kisi dua kolom di ponsel; test `the reference list is a two-column grid on a phone and a strip on desktop` |
| Post referensi dari Apify per provinsi | [x] | `PostRefresher`, `POST /api/v1/instagram-posts/refresh`, `instagram-posts:refresh`; 10 post per provinsi; baris kurang dari 6 jam dijawab dari penyimpanan; test `the best ten posts replace the province rows`, `the picker filters posts by the account province and the static catalogue is gone`, `a province whose rows are still fresh costs no Apify call` |
| Refresh referensi sekali bayar | [x] | `PostRefresher::FRESH_HOURS` 6 jam; tombol picker mengirim `force: true`; perintah `instagram-posts:refresh --force`; test `forcing refresh spends the call even inside the freshness window`, `the command passes --force through to the refresher` |
| Refresh satu provinsi dan unduhan paralel | [x] | `location` membatasi request ke provinsi akun terpilih; `set_time_limit(120)`; `PostImageStore::downloadMany` mengunduh gambar satu pool (10 concurrent) alih-alih satu per satu; test `a refresh can be narrowed to the picked province`, `a province outside the caller accounts is refused`, `several posts are downloaded together and keep their own pictures` |
| Create modal di halaman asal | [x] | `CreateProvider` di `app.tsx`; `?create=1&draft=<id>`; backdrop halaman yang sedang aktif; data dari `GET /api/v1/create-data`; test `the create flow is a standalone component hosted above the pages`, `the picker gets a same-origin preview and the classifier verdict` |
| Reels dari satu video | [x] | `ContentType::Reels`, aspect `9/16`; unggah video MP4/MOV maksimal 300 MB; wizard memaksa satu slide dan menampilkan pemutar video; template menggambar cover 9:16 dari frame pertama; simpan `media_urls[0]` video + `rendered_media_urls[0]` cover; test `a reels draft accepts the reels type and the nine by sixteen aspect`, `a ready reel saves with exactly one video`, `a ready reel refuses a second video`, `a video upload is stored and answered with its kind` |
| Gambar picker dan verdict referensi | [x] | `preview_urls` same-origin membetulkan gambar saat `MEDIA_PUBLIC_URL` mati; `usable` menyimpan verdict classifier; status line `Good reference`/`Not recommended` tanpa pill; peringatan server netral; test `the picker gets a same-origin preview and the classifier verdict`, `classifier picks are usable and engagement fill-ups are not` |
| Wizard tiga langkah terkunci | [x] | `CreateWizard`, `WizardStepNav`, `stepComplete` |
| Kanvas template dengan aksen per template | [x] | `TemplateSlide` menulis `--template-accent`, `--template-tag-bg`, `--template-footer-bg` |
| Template default dari database | [x] | `DefaultTemplateCatalog` + `DefaultTemplateSeeder`; sembilan template default `custom-overlay` dan 16 template regional per pengguna, marker `users.default_templates_seeded_at`, endpoint `POST /api/v1/templates/restore-defaults`; test `DefaultTemplateSeederTest`, `TemplatesPageTest` |
| Satu kisi template yang dapat diedit | [x] | Halaman Templates hanya membaca `customTemplates` dari database; setiap kartu punya Edit dan Delete; tombol Restore defaults mengembalikan yang terhapus tanpa menimpa editan |
| Template per peran slide | [x] | `config.designMode='per-role'` dan `config.roles.{cover,content,cta}`; resolver `template-role-config.ts`; AI Vision menerima `role`; builder punya mode referensi tunggal/per slide, referensi terpisah, dan Copy from Cover; slot wizard mengikuti peran |
| Latar sintetis berlabel pada pratinjau | [x] | `syntheticBackdrop`, label `Synthetic backdrop` |
| Simpan draf lewat API | [x] | `apiRequest`; draft melewati render snapshot slide, lalu `router.reload`/visit ke tab `all`; target membawa `media_urls`; sumber berita ikut tersimpan |
| Publish now dan Schedule dari wizard | [x] | `POST /api/v1/contents/{id}/schedule`; `pages/create.tsx` memanggil publish atau schedule setelah simpan; test `the wizard can schedule a draft for a future time`, `a publish action publishes the saved draft after saving it`, `the create page acts on the action the wizard reported`; galat tanpa akun menunjuk `instagram_account_id` |
| Edit draf memulihkan seluruh teks | [x] | `draftFromContent` membaca `supporting_text`, `cover_category`, `slide_headlines`, `slide_bodies`, `text_style`; test `editing a saved draft restores its opening, category, slide copy and text sizes` |
| Batal generasi tidak menimpa wizard | [x] | `run` ref di `use-ai-generation.ts`; retry memakai PATCH draf yang sama |
| Karosel 2–5 slide | [x] | Server dan wizard menerima 2–5; test `a two slide carousel can be saved as ready`, `a two slide carousel can be published` |
| Generasi teks AI | [x] | `useAiGeneration`, `GenerateContentTextJob`, gateway 9router |
| Aksi Hook dan Shorten | [x] | `useTextRewrite` dan `POST /api/v1/text/rewrite`; `TextField` menampilkan Hook/Shorten pada Cover title, Point title, Opening text, dan Explanation; test `TextRewriteTest`, `WizardDetailStepTest` |
| Refresh Batch Reference | [x] | Tombol `Refresh` memanggil news/instagram refresh dan memuat ulang props; test `BatchTest` |
| Slot Sentiment ringkas | [x] | Cover 64×80 di samping teks; input Slides aktif dan jumlah berbeda membuat seed baru; test `SentimentContentTest` |
| Loader Sentiment | [x] | `GenerationDialog` memakai `AiProcessView`; setelah selesai otomatis membuka wizard Create di Media; test `NewsSearchTest`, `WizardOrchestrationTest` |
| Gambar Sentiment multi-slide | [x] | `slideUrls` memilih daftar slide terpanjang dari target/versi, sehingga gambar batch AI pada Sentiment tampil; test `ContentGridTest` |
| Aturan CTA | [x] | `CtaCopy` memvalidasi judul kesimpulan/closing copy; tombol `Simpan & Bagikan` tetap; test `CtaCopyTest` |
| Closing dari LLM | [x] | Prompt mengisi `slide_headlines[last]` sebagai judul kesimpulan dan `slide_bodies[last]` sebagai closing text |
| Nada jurnalis dan caption panjang | [x] | `ContentCopyPrompt::VOICE_RULES` (pelaku disebut, angka konkret, variasi panjang kalimat, daftar klise dilarang) dan `CAPTION_RULES` (600–1400 karakter, pembuka + 3–5 baris 📌 + penutup + pertanyaan); `StancePrompt` memakai blok yang sama; `GOOGLE_AI_TEMPERATURE` 0.7; caption tipis dicatat sebagai peringatan, bukan kegagalan; test `ContentCopyPromptTest` |
| Hashtag selalu berawalan `#` | [x] | `GenerateContentTextJob::normalizeHashtags` menambah `#`, menyatukan tag berspasi jadi PascalCase, membuang duplikat, batas 8; `CreateFlow` menggabungkan array dari API jadi satu string untuk wizard; test `hashtags leave the job as prefixed pascal case tags` |
| Closing text tidak menggantung | [x] | `CtaCopy` menolak kalimat yang berakhir pada kata sambung/depan dan yang dibuka "Ini/Tersebut/Hal ini"; prompt memuat aturan 2 kalimat 20–35 kata plus contoh benar dan salah; slide lain dicatat sebagai peringatan log; test `the closing copy rejects a hanging clause and a subjectless opening` |
| Stance pro/kontra berargumen | [x] | `StancePrompt::ARGUMENT` memberi tesis, tiga langkah argumen, dan batas serangan per stance; `EVIDENCE_RULES` memisahkan penilaian dari fakta dan melarang menyalin kalimat sumber; `slide_contexts` berbeda per stance lewat `GenerateContentTextJob::focusPlan`; `story.claim` jadi satu-satunya tesis; test `each stance plans its slides around a different question`, `StancePromptTest` |
| Konteks stance tidak melebar | [x] | `TextUniqueness::driftViolations` menandai draf yang sebagian besar slide-nya tidak menyebut nama, lembaga, tempat, atau angka dari sumber; putaran perbaikan sekali lalu peringatan log, bukan kegagalan; test `the drift guard only fires when most slides name nobody from the source` |
| Frasa klise ditolak mesin | [x] | `BannedPhrases` memuat 16 frasa dan `ContentCopyPrompt::VOICE_RULES` wajib memuat semuanya; `styleViolations()` memakai satu putaran perbaikan lalu peringatan log; test `BannedPhrasesTest`, `a stock phrase costs one repair pass but never the draft` |
| Body cover wajib terisi | [x] | Kontrak prompt berubah dari "cover may be empty" menjadi wajib berisi; body cover kosong jadi pelanggaran yang diperbaiki sekali lalu dicatat; test `an empty cover body costs one repair pass` |
| Sentence case di seluruh draf | [x] | Aturan pindah ke `ContentCopyPrompt::VOICE_RULES` sehingga Create dan Sentiment berbagi satu aturan judul; body slide dibatasi 35 kata oleh `styleViolations()`; test `the prompt asks for sentence case and a filled cover` |
| Scrollbar template | [x] | Picker Location dan Template memakai `ScrollArea` shadcn dengan tinggi dialog terkunci; scrollbar terlihat |
| Template Editorial Card | [x] | Kartu putih auto-height, handle akun kapital, tiga pill closing, tanpa counter; test `TemplateCatalogueTest` |
| Refresh Kalsel | [x] | Actor hashtag memakai `resultsType: posts` agar `videoUrl`/cover ikut; live refresh Kalsel menyimpan 10 post (1 image, 6 carousel, 3 Reels) |
| Video Detail | [x] | `draftFromContent` mendeteksi video dari `slide_media_types`/URL; kartu memakai cover atau frame video; pilihan cover langsung tersimpan sebelum capture resolusi penuh |
| Reels carousel AI | [x] | Reels + slide >1 menjadi Carousel: slide 1 video, slide 2+ gambar AI; test `CreateAiFlowTest` |
| Carousel video campuran | [x] | `InstagramPublisher` membuat child container berurutan untuk gambar dan video; video dirender dengan overlay dan disimpan per slide; test `PublicationTest` |
| Reels cover dan trim | [x] | Handle memakai akun target; durasi video memicu trim; frame fallback ke cover; test `CreateAiFlowTest`, `WizardDetailStepTest` |
| AI composition Reels | [x] | `ContentGenerationController` menerima `ContentType::Reels`; test `ContentGenerationTest` |
| Scrape Reels | [x] | `PostVideoStore` mengunduh video ke `/storage`; `video_url` menyimpan salinan lokal, picker menandai Reels, seed wizard memakai video 9:16; test `PostVideoStoreTest`, `PostRefresherTest`, `CreateAiFlowTest` |
| Field statis Editorial Card | [x] | Category dan Opening text read-only; AI mempertahankan nilai sumber lewat `locked_fields`; test `ContentGenerationTest`, `WizardDetailStepTest` |
| Readiness save seragam | [x] | Semua template memakai `stepComplete`/`missingForStep` yang sama; category dan opening tidak lagi menjadi gerbang save; Editorial Card hanya read-only; test `WizardDetailStepTest`, `RenderedSlideSaveTest` |
| Render media saat save | [x] | Save draft merender bila fingerprint berubah dan menyimpan `rendered_media_urls`; Schedule/Publish memakai ulang render yang fingerprint-nya cocok; render gagal menghentikan save; test `ContentUpdateTest`, `RenderedSlideSaveTest` |
| Pratinjau konten seragam | [x] | `ContentPreview` memakai role cta, text style tersimpan, dan handle akun; detail/grid/strip/dashboard/batch mengirim handle; test `ContentPreviewTest` | `ContentPreview` memakai role cta, text style tersimpan, dan handle akun; detail/grid/dashboard mengirim handle; test `ContentPreviewTest` |
| Kredit sumber | [x] | `show_source` di tab Text slide 1 mengatur baris `Sumber:` di kanan atas kanvas; `credit_in_caption` di bawah caption menambah/menghapus baris source segera; photo credit tidak lagi ditampilkan atau diminta; caption tidak menduplikasi baris |
| Teks template Indonesia | [x] | Sampel cover/content, fallback body, footer `Baca selengkapnya`/`Geser`, kategori `BERITA`, dan `Latar sintetis` memakai bahasa Indonesia |
| Desain closing slide | [x] | `ClosingPanel` full-bleed: judul kesimpulan, closing text, tombol `Simpan & Bagikan`; tanpa badge/handle; test `WizardPrimitivesTest`, `WizardDetailStepTest` |
| Retry teks 503 | [x] | `RiverTextGenerator` mengulang 503/koneksi maksimal 3 kali dengan jeda; test transien 503 |
| Generasi gambar AI | [x] | `GenerateImageBatchJob` lewat Cloudflare langsung; satu model `@cf/black-forest-labs/flux-1-schnell`; satu request JSON per slide; test `ImageGenerationBatchTest` |
| Wajah anonim slide 2+ | [x] | Slide 1 memakai foto sumber; slide 2+ selalu text-to-image tanpa reference; wajah boleh terlihat tetapi anonim dan berbeda; tidak ada classifier figure atau scene press-conference; test `ImageGenerationBatchTest` |
| Prompt gambar kontekstual | [x] | `ImagePromptBuilder` satu-satunya penulis prompt; `slide_visual_briefs` (Inggris, dari LLM) dipakai lebih dulu, copy slide jadi cadangan; shot type per peran (wide/close-up/elevated), klausa `Indonesian setting`, ruang kosong untuk judul dan caption; `CloudflareImageGenerator` meneruskan prompt apa adanya; `SUBJECT_HUMAN_ACTIVITY` bebas gaya; test `ImagePromptBuilderTest` |
| Katalog gaya gambar | [x] | `ImageStyle` 16 gaya dalam 4 keluarga, tiap gaya punya `label`, `group`, `description`, dan empat frasa prompt di `ImageStyleProfile`; `GET /api/v1/image-styles` di-cache satu jam sehingga pemilih tidak menghardcode daftar; test `ImageStyleCatalogueTest` |
| Pemilih gaya di setup dan Detail | [x] | `ImageStylePicker` (grid berkelompok) dan `ImageStylePopover` (tombol ringkas) dipakai di header langkah Reference dan di tab Text; pilihan disimpan sebagai `image_style` draf; `useImageStyles` memakai katalog server dengan daftar cadangan bila gagal; test `the endpoint serves the catalogue to the picker` |
| Gambar per slide di tab Media | [x] | Tab Media punya blok `Draw this slide`: satu permintaan batch untuk satu indeks dengan `style` dan `replace`, `drawSlideImage` menunggu batch lalu menaruh URL ke slide itu; backend menerima `styles` per slide dan `replace`; test `a per-slide style override reaches that slide prompt only`, `replace lets an operator redraw a slide that already has a picture` |
| Kontrak payload gambar | [x] | Cloudflare hanya menerima `prompt` dan `steps`; properti lain dijawab `400 AiError: Additional or unevaluated properties`, jadi tidak ada seed dan retry bisa menghasilkan gambar berbeda; test `the provider payload carries only a prompt and a step count` |
| Batas tunggu generasi | [x] | `GENERATION_WAIT_MS` 3 menit, pesan menyebut worker antrean |
| Slide Publication lengkap | [x] | `PublicationStep` memakai `slidesFor(total, draft.slides)`; `SlideTrack` membiarkan parent memotong; tab Slide 2/Closing tampil; test `WizardPublicationStepTest` |
| Draft mewarisi template akun | [x] | `emptyDraft(accountName, templateId)` |
| Tombol refresh berita | [x] | `CreatePickDialog` tombol `Refresh` → `POST /api/v1/news/refresh` atau `POST /api/v1/instagram-posts/refresh`; `NewsRefresher` dipakai bersama perintah terminal; test `the picker offers a refresh that stays open and reports failure`, `the refresh endpoint is not scheduled` |
| Log aksi sinkron dan asinkron | [x] | `JobLogRecorder::recordSync()` mencatat aksi provider di `job_logs` dengan queue `sync`, status, HTTP, durasi, dan error; `RefreshInstagramPostsJob` melempar ulang error agar `JobFailed` tercatat; test `a synchronous AI action is recorded and visible in the console`, `a failing synchronous template action is recorded as failed` |
| Pratinjau proses AI di dalam setup | [x] | `AiProcessView` menggantikan isi setup alih-alih menumpuk dialog; `CreateAiProcessDialog` dihapus; test `generated draft runs a process view and lands on media` |
| Keadaan memuat dan galat pada alur Create | [ ] | Keadaan kosong ada; memuat dan galat belum |
| Audit ukuran 375, 768, 1280, 1440 | [ ] | Diperiksa 390 dan 1440 |
| Publish now dan Schedule hanya untuk akun yang benar-benar bisa terbit | [x] | `capabilities.publication` di `InstagramAccountResource` menuntut referensi Composio; `PublicationStep` mematikan tombol dan switch beserta alasannya; akun demo seeder (tanpa `ca_`) tidak menawarkan aksi terbit; test `PublishCapabilityTest` |
| Audit modul Create | [!] | Menunggu PO |

### 3b. Content

| Butir | Status | Bukti |
| --- | --- | --- |
| Kisi 4:5 dan strip draf | [x] | `ContentGrid`, `DraftStrip`, `MediaTile`; strip memakai panah chevron dan mask dua sisi seperti referensi |
| Tab All, Published, Drafts dengan jumlah | [x] | `ContentTabs` |
| Paginasi delapan kartu | [x] | `PAGE_SIZE = 8` |
| Dialog detail dengan carousel | [x] | `ContentDetailDialog`, `SlideTrack`, `SlideDots`, `useSlideSwipe` |
| Detail sebagai kartu balik dua sisi | [x] | `CardFlip` (`components/kokonutui/card-flip.tsx`, MIT, lokal); sisi depan post dan karosel, sisi belakang caption, hashtag, dan fakta; tekan di mana pun membalik kartu; kartu diam tanpa tilt atau seret; test `the detail is a flip card inside the dialog shell`, `the card turns horizontally, and a press on either face turns it`, `the front face carries the post and its carousel`, `the back face carries the caption, hashtags and the three facts`, `the dialog panel is invisible so only the card shows` |
| Semua draf tampil, selesai atau belum | [x] | `ContentController` tanpa saringan `draft_ready_at`; test `the content page lists unfinished drafts as well as finished ones` |
| Pratinjau menggambar template, bukan foto sumber | [x] | `ContentPreview` di strip draf, kisi Content, kisi Analytics, dan dialog detail; test `ContentPreviewTest`, `every grid card draws the post through its template` |
| Array bersarang pada props | [x] | `ContentResource` me-resolve `versions`/`targets`; test `nested collections reach the page as arrays` |
| Edit draf memperbarui barisnya sendiri | [x] | `draftContentId` diisi dari `?draft=` sehingga simpan mengirim PATCH, bukan POST; tanpa ini setiap edit meninggalkan draf kembar; test `EditDraftIdentityTest` |
| Gambar lintas host masuk kanvas | [x] | `POST /api/v1/media/proxy` menjawab path `/storage/...` same-origin (bukan URL berhost), karena gambar lintas origin membuat ekspor gagal dengan galat CORS; test `a proxied picture is answered as a path on this origin` |
| Notifikasi di halaman Create | [x] | Halaman itu dulu menggambar `<main>` sendiri, bukan `AppLayout`, sehingga `Toaster` tidak terpasang dan semua toast bisu; kini `Toaster` terpasang di halaman Create; test `CreateToastsVisibleTest` |
| Slide hasil template dikirim ke Instagram | [x] | `lib/slide-snapshot.ts` merender tiap slide 1080px di browser saat simpan, unggah lewat `POST /api/v1/media`, simpan ke `content_targets.rendered_media_urls`; `InstagramPublisher` memakai kolom itu; test `RenderedMediaTest`, `RenderedMediaRequiredTest`, `RenderedSlideSaveTest` |
| Fingerprint render | [x] | `renderFingerprint` mencakup template, media, copy, source, dan text style; target menyimpan `rendered_fingerprint`; render dipakai ulang hanya saat fingerprint sama |
| Foto dari host lain masuk kanvas | [x] | `POST /api/v1/media/proxy` menyalin gambar publik ke origin ini (CORS), menolak host privat; test `MediaProxyTest` |
| Draf lama tanpa slide render ditolak saat terbit | [x] | Gerbang `PublicationGuard::assertTargetMedia` menjawab 422 dengan langkah perbaikan, bukan menerbitkan foto mentah; draft lama perlu disimpan ulang dari wizard; test `a draft with no rendered slide fails instead of publishing its photograph` |
| Hapus draf dan hapus massal | [x] | `DELETE /api/v1/contents/{id}`, `DELETE /api/v1/contents/bulk`; UI memanggil lewat `fetch` lalu `router.reload()` |
| Publish draf dari UI (massal) | [-] | Aksi terbit massal di toolbar mode pilih dihapus; penerbitan dimulai dari wizard Create. `POST /api/v1/contents/publish` tetap ada dan dipakai `pages/create.tsx` |
| Filter akun, platform, dan rentang | [x] | `ContentFilters` satu tombol `Filters` dengan panel tiga sumbu; test `the account filter matches on the handle both collections share`, `the filters are one control that opens three axes` |
| Pencarian teks di Content | [ ] | Belum ada; yang ada hanya filter tiga sumbu |
| Aksi cancel dari UI | [x] | Kartu jadwal di halaman Schedule memanggil `POST /api/v1/publications/{id}/cancel` |
| Aksi reconcile dari UI | [!] | Rute API ada; UI belum memanggilnya |
| Audit ukuran 375, 768, 1280, 1440 | [ ] | Diperiksa 390, 640, 700, 767, 1440 |
| Audit modul Content | [!] | Menunggu PO |

### 3c. Accounts

| Butir | Status | Bukti |
| --- | --- | --- |
| Tabel Account, Location, Status | [x] | `pages/accounts.tsx` |
| Tiga KPI | [x] | Total, Connected, Disconnected |
| Dialog detail dengan carousel template | [x] | `AccountDetailDialog`, `AccountTemplateCarousel` |
| Hubungkan akun lewat Composio | [x] | `POST /api/v1/instagram-accounts`, callback ke `/simedia/accounts` |
| Putuskan akun tanpa gagal saat provider menolak revoke | [x] | `disconnect()` menangkap 400 Instagram, `external_status` tetap jujur |
| Wizard setup dua langkah | [x] | `AccountSetupWizard`, `AccountLocationStep`, `AccountTemplateStep` |
| Katalog 38 provinsi | [x] | `config/regions.php`, `ProvinceCatalogueTest` |
| Reconnect meminta setup ulang | [x] | `completeConnection` mengosongkan `location` dan `template_id` |
| Sesi koneksi tidak dikunci ke id dari respons link | [x] | `pendingKey` per pengguna; test `a completed session accepts the reference the provider actually issued` |
| Sesi koneksi bertahan saat provider belum ACTIVE | [x] | `completeConnection` membaca sesi tanpa menghapusnya sampai identitas tersimpan; balasan 409; test `a session survives a provider that is not ACTIVE yet, so the operator can retry` |
| Koneksi yang belum siap dicoba ulang dari halaman | [x] | `RETRY_DELAYS_MS` 1, 2, dan 4 detik di `pages/accounts.tsx`; kegagalan memuat ulang props; test `a connection that is not ready yet is retried before the page gives up` |
| Detail akun sebagai kartu balik | [x] | `AccountDetailDialog` memakai `CardFlip`; sisi depan carousel template, sisi belakang fakta akun dan aksi koneksi; test `the account detail is a flip card with the template in front and the facts behind` |
| Audit modul Accounts | [!] | Menunggu PO |

### 3d. Analytics dan Dashboard

| Butir | Status | Bukti |
| --- | --- | --- |
| Empat KPI, satu grafik gabungan | [x] | `AnalyticsKpiRow`, `AnalyticsChart` dengan sumbu views dan engagement |
| Kisi pos dengan metrik saat hover | [x] | `MediaTile` dengan prop `stats` |
| Metrik tidak tersedia ditandai, bukan nol | [!] | Menunggu sumber metrik nyata (PRD §11) |
| Seri harian penuh 90 hari, hari kosong nol | [x] | `AnalyticsController`, test jendela |
| Satu aturan tanggal terbit | [x] | `publishedAt` di `lib/content-grid.ts` |
| Grafik kosong memakai keadaan kosong | [x] | `AnalyticsChart` |
| Dashboard satu snapshot | [x] | `lib/dashboard.ts` |
| Strip perhatian hanya saat ada kegagalan | [x] | Mengembalikan `null` saat `count === 0` |
| Audit PO Analytics dan Dashboard | [!] | Menunggu PO |

### 3e. Sentiment

| Butir | Status | Bukti |
| --- | --- | --- |
| Pencarian keyword dan daftar keyword tersimpan | [x] | `SentimentSearchBar`, `POST /api/v1/sentiment-searches`, `SentimentController`; aktor `themineworks~instagram-keyword-posts-scraper` dengan mapping skema; video ikut sebagai cover; chip membuka `?keyword=` tanpa panggilan penyedia |
| Gerbang caption kata utuh | [x] | `KeywordGate`; hashtag dan nama akun bukan bukti; test `the gate refuses a post whose only tie to the keyword is a hashtag`, `the gate does not match the keyword as a piece of a longer word` |
| Slide dan loader detail | [x] | Akun + Slides horizontal di desktop; `GenerationDialog` tersendiri memakai `GenerationProgress` lima tahap; `stance` memilih system prompt server |
| Detail post satu kolom | [x] | `SentimentDetailDialog` memakai `max-w-2xl` dan tinggi tetap; cover 128px, caption Read more + area gulir, alasan, akun, stance dalam satu kolom |
| Sentimen artikel | [x] | `NewsSentimentClassifier` mengisi `sentiment`, alasan, dan waktu; maksimum 8 artikel per halaman; gagal model tetap `Unrated` |
| Artikel dapat dibuat konten | [x] | Tombol `Generate` per artikel; `POST /news/{id}/contents` menyemai Content, lalu pipeline Create menulis teks dan membuka wizard |
| Scroll dan lokasi Reference | [x] | Grid memakai `ScrollArea`; tab Instagram menampilkan provinsi akun di baris scope |
| Kartu referensi Create | [x] | Cover 4:3 + badan `bg-card`; judul `text-foreground`, metadata muted, quality sebagai baris teks; external link terpisah |
| Grid referensi gabungan | [x] | `SentimentReferenceCard` menampilkan post dan artikel dalam satu grid; post ber-rank lebih dulu, artikel terbaru setelahnya; tombol `Find articles`/`Refresh articles` di header |
| Pencarian artikel langsung | [x] | `NewsKeywordSearcher` membaca halaman pencarian Antara/Kompas/Detik serta RSS CNN/CNBC/Kumparan dan sitemap Narasi; cache 30 menit; hasil di-upsert ke `news_items`; test `NewsSearchTest` |
| Referensi artikel berita | [x] | Maksimum 8 `news_items` dari 30 hari terakhir yang cocok dengan keyword; artikel tampil di panel halaman dan tidak lagi dipilih di dialog post |
| Batas 10 post berita teratas | [x] | `NewsGate` menyaring berita; jendela 30 hari; skor `likes + 2 × comments`; `rank` 1–10; baris lama tanpa Content dihapus |
| Klasifikasi dua kelas | [x] | `SentimentClassifier`; jawaban di luar kelas atau post yang dilewati menolak seluruh proses; test `a verdict outside the two classes refuses the run`, `a post the model skipped refuses the run rather than being guessed` |
| Pencarian ulang mempertahankan putusan dan tautan Content | [x] | `SentimentSearcher` hanya mengklasifikasi post baru; test `a re-search does not pay to classify posts it already judged`, `searching again keeps the verdict and both drafts` |
| Dua slot Content terpisah | [x] | `SentimentContentSeeder`, `POST /api/v1/sentiment-posts/{id}/contents`; `Stance` memisahkan arah dari kelas; satu Content per slot, generate ulang menambah versi AI |
| Pipeline Create | [x] | Detail menyerahkan generation ke `GenerationDialog`; pipeline teks dan gambar dipakai bersama `useAiGeneration`; `Open in Create` tetap dari hasil Content |
| Empat keadaan data | [x] | Kosong sebelum keyword, kerangka saat mencari, galat di bawah kolom, kisi terisi |
| Audit ukuran 390 dan 1440 | [x] | Diperiksa di browser pada kedua lebar, tema terang dan gelap |
| Nama akun Schedule | [x] | Kolom `9.5rem`, cover 36×45, nama dua baris `break-all`; time full width |
| Skeleton per modul | [x] | `PageSkeleton` punya layout Schedule, Sentiment, dan Batch; `PageLoadingBoundary` memetakan rute baru |
| Play video hanya ikon | [x] | `VideoPlayToggle` selalu berukuran 64px di tengah; klik kanvas luar tidak memutar video; MediaCrop memakai tombol yang sama |
| Gutter scroll akun | [x] | Daftar akun memakai `ScrollArea` dengan `pr-3`; scrollbar tidak menimpa teks/cek |
| Preflight video panjang | [x] | `probeVideoDuration` membaca metadata tersembunyi; video >20 menit tidak merender player, hanya alert |
| Ikon media stroke | [x] | Foto + kotak `PlayIcon` bertumpuk; weight `light` + border `3px`, play `bold`, stroke `text-muted-foreground` |
| Latar login BackgroundPaths | [x] | `components/kokonutui/background-paths.tsx`; token `bg-background`/`text-muted-foreground`; login memakai `min-h-svh` |
| Audit modul Sentiment | [!] | Menunggu PO |

## 4. Modul backend

| Modul | Status | Catatan |
| --- | --- | --- |
| Fondasi | [x] | Autentikasi sesi, limiter, rute terlindungi, binding milik pengguna (404, bukan 403) |
| Content | [x] | Store, update, hapus, hapus massal, pilih versi, publish |
| Create | [x] | Draf disimpan lewat API; media diunggah ke `POST /api/v1/media` |
| Accounts | [x] | Composio: connect, complete, verify, reconnect, setup, disconnect; balasan 409 saat provider belum ACTIVE dan sesi tidak dibuang; identitas Composio stabil antar-environment via `users.composio_user_id` (UUID untuk user baru, backfill `(string) id` untuk user lama; test `ComposioUserIdTest`); verifikasi akun terjadwal harian via `accounts:verify` (03:00, `VerifyAccountsCommandTest`; berhenti dan keluar dengan kode 1 saat Composio membalas 429, tanpa mengubah status akun) |
| Berita | [x] | `NewsRefresher` menulis `news_items`; dipakai `news:refresh` dan `POST /api/v1/news/refresh` dari tombol picker |
| Post referensi Instagram | [x] | `PostRefresher`, `ApifyInstagramClient`, `PostClassifier`, `PostImageStore`; `instagram-posts:refresh` dan `POST /api/v1/instagram-posts/refresh`; jendela segar 6 jam dan `--force` |
| Jadwal | [x] | `POST /contents/{id}/schedule` dan `PATCH /publications/{id}/schedule` (hanya `PENDING`); `reschedule()` menolak waktu lampau; test `a pending publication can be moved to another time`, `a changed hour goes through the reschedule endpoint` |
| AI teks | [x] | `GoogleAiTextGenerator` lewat Google AI Studio (seluruh copy, rewrite, batch, dan klasifikasi; `RiverTextGenerator` dihapus) |
| Rate limit gambar | [x] | Bucket Cloudflare; kuota harian habis langsung menggagalkan batch; test `ImageBatchRateLimiterTest`, `ImageGenerationBatchTest` |
| AI gambar | [x] | `CloudflareImageGenerator`, `ImageReferenceFetcher`, `ImageDraftWriter`, `ImageBatchRateLimiter` |
| Publikasi | [!] | `InstagramPublisher` lewat Composio, termasuk container `REELS` dengan `video_url`, `cover_url`, dan `share_to_feed`; diuji dengan `Http::fake` (`PublicationTest`); terbit ke Instagram nyata belum dibuktikan dan menunggu terowongan media publik |
| Metrik | [x] | `post_metrics` diisi manual dari `INSTAGRAM_GET_IG_MEDIA_INSIGHTS` lewat tombol Analytics; tanpa scheduler |
| Sentiment | [x] | `sentiment_posts`, `KeywordGate`, `SentimentClassifier`, `SentimentContentSeeder`, `SentimentSearcher`, dua endpoint API, aktor Apify keyword; test `SentimentSearchTest`, `SentimentContentTest` |

### 4a. Sumber berita

| Hal | Status | Bukti |
| --- | --- | --- |
| Antara, CNN Indonesia, CNBC Indonesia | [x] | Ketiganya menjawab RSS asli dengan gambar per item |
| Kompas, Detik, Kumparan, Narasi | [x] | Adapter PHP: indeks `indeks.kompas.com`, sitemap Detik/Kumparan/Narasi; fixture parser dan `news:refresh --dry-run` |
| Dua puluh artikel seimbang per edisi | [x] | Limit 20; kandidat dipilih round-robin per sumber; edisi lama dipertahankan bila hasil kurang dari batas, kurang dari dua sumber, atau satu sumber melebihi 50%; test `twenty items are balanced across Antara, Detik, and Tribunnews`, `a short refresh keeps the previous national edition` |
| RSS regional Detik dan Tribunnews | [x] | `Provinces::feedsFor()` menggabungkan Antara, Detik Regional, dan Tribunnews Daerah; parser menerima URL Tribun `/section/<id>/slug` dan memperbaiki deklarasi US-ASCII yang berisi UTF-8; test `every regional feed is a verified publisher host and feedsFor merges them`, `a feed that declares US-ASCII but sends UTF-8 bytes still parses` |
| Identitas baris: url + edisi | [x] | Indeks unik `news_items_url_scope_location_id_unique` pada `(url, scope, COALESCE(location_id, ''))`; test `a national article can be stored once but not twice` lulus di PostgreSQL dan SQLite |
| Edisi lokal per provinsi akun | [x] | Satu edisi per provinsi tempat akun terhubung; `ProvinceNewsCollector` membaca desk Antara, Kompas, Detik, Kumparan, Narasi, CNN, dan CNBC |
| Refresh berita lebih cepat | [x] | Sumber dan halaman artikel diambil lewat `Http::pool`; feed nasional di-cache per refresh; `KompasIndexReader` paralel. Live: Nasional 7 detik, DKI lokal 13 detik (sebelumnya 26–40 detik) |
| Lebar referensi | [x] | Langkah Reference 920px agar empat kartu 208px muat penuh; langkah lain tidak berubah |
| Prev setup | [x] | Media kembali ke Reference (AI) atau How (manual); Reference kembali ke Source; Source tetap dianggap dijawab |
| Retry publikasi | [x] | Kartu detail menampilkan `Retry publication` saat publikasi `FAILED` dan konten masih draf; memanggil endpoint publish lalu reload |
| Rasio detail konten | [x] | Dialog detail menurunkan lebar dari rasio dan tinggi, lalu tinggi dari lebar; canvas 4:5/1:1/9:16 tidak diregangkan dan menyusut dengan rasio tetap |
| External link referensi | [x] | Kartu artikel dan post punya ikon tautan di kiri atas; membuka tab baru tanpa memilih kartu |
| Data demo | [x] | 1 akun, 50 published dengan rasio 4:5/1:1/16:9 bergantian, 10 draft, metrik harian tersebar hingga 90 hari |
| Akun picker dan seed | [x] | Subtitle akun memakai provinsi, bukan username; langkah Account tinggi 540px di desktop dan daftar menggulir; seed demo menjadi 1 akun di 1 provinsi |
| Animasi pita rasio | [x] | Satu highlight bergeser 200ms antar rasio; reduced motion dimatikan |
| Video trim | [!] | Tab Crop di Detail: cover, timeline dua handle, original audio; encoding/persistensi menunggu FFmpeg |
| Panah carousel seragam | [x] | `CarouselArrow` dipakai di picker, draft strip, detail konten, template akun, Detail, dan Publication |
| Label lokasi picker | [x] | Cakupan `Local` menyebut provinsi di toolbar dengan `MapPinIcon`; `National` tidak menampilkan lokasi; tanpa provinsi menampilkan `No province set` |
| Refresh post Instagram cepat | [x] | `PostImageStore` menyimpan satu cover per post; refresh async lewat `RefreshInstagramPostsJob`, endpoint status, picker polling. Worker antrean wajib hidup |
| Berita lokal maksimal 3 hari | [x] | `news.local_max_age_days=3`; refresh menggabungkan baris lama yang masih muda dengan kandidat baru, memilih 10 terbaru secara seimbang, dan mengganti yang paling lama; test `a local refresh keeps the newest ten and replaces the oldest two` |
| Alert berita lokal tanpa artikel baru | [x] | `created` dihitung dari URL baru; edisi lokal mengirim warning `no new local articles`; picker menampilkannya sebagai notice netral; test `a local refresh with no new urls says so and keeps the edition` |
| DKI Jakarta punya edisi lokal | [x] | Sebelumnya tidak punya `feed`; sekarang memakai Antara `metro.xml` plus pencarian sumber lain; live refresh menyimpan 10 baris |
| Tidak mencampur nasional dan lokal | [x] | Edisi lokal tidak pernah membaca kabel nasional |
| Provinsi tanpa desk tidak dapat edisi lokal | [x] | `provinceCandidates()` mengembalikan `[]` |
| Kata kunci provinsi mencakup kabupaten/kota | [x] | `config/regions.php`; "Batola" = Barito Kuala |
| Desk Antara terverifikasi hidup | [x] | 32 dari 38 provinsi; DKI Jakarta, Sulawesi Barat, Maluku Utara, Papua Barat Daya, Papua Pegunungan, Papua Selatan tidak punya desk |
| Hasil live terakhir | [x] | 12 Nov 2026: Nasional 10; DKI Jakarta 10 baris lokal setelah collector baru |
| Tanpa data seeder | [x] | `DemoNewsSeeder` dihapus; `news_items` dan `instagram_posts` kosong setelah `migrate:fresh --seed`, diisi hanya oleh `news:refresh`/`instagram-posts:refresh` atau tombol `Refresh`; test `the seed leaves both reference lists empty` |

## 5. Pekerjaan tertunda

Diurutkan dari yang paling menghalangi.

| # | Butir | Kenapa | Ukuran |
| --- | --- | --- | --- |
| 1 | **Worker antrean tidak berjalan** | AI dan publikasi hanya maju bila worker hidup. Tanpa worker, generasi berhenti di `pending` sampai batas tunggu 3 menit | Sedang, lingkungan |
| 2 | **Terowongan media publik** | Instagram menarik media dari URL publik. Tanpa terowongan, publikasi nyata gagal di `assertMediaReachable` | Sedang, lingkungan |
| 3 | `NarasiSitemapParser` jadi kode mati | Hanya dipakai test-nya sendiri setelah Narasi tidak terjangkau | Ringan |
| 4 | Simpan draf lewat UI belum teruji ujung ke ujung | Jalur API dan redirect sudah diverifikasi; pengisian form penuh belum | Ringan |
| 5 | `cover_handle` baris lama kosong | 13 draf lama tampil `@account`; draf baru benar | Ringan, data |
| 6 | Pencarian teks di Content | Filter tiga sumbu ada; pencarian teks belum | Sedang |
| 7 | Aksi cancel, ubah jam, dan reconcile dari UI | Cancel dan ubah jam sudah tersambung dari kartu jadwal. Rekonsiliasi publikasi `UNKNOWN` masih hanya lewat API | Sedang |
| 8 | Keadaan memuat dan galat pada Content dan Create | Hanya keadaan kosong yang ada | Sedang |
| 9 | Audit ukuran 375, 768, 1280 | Baru 390, 640, 700, 767, 1440 | Sedang |
| 10 | Provenance Instagram pada payload | `buildSavePayload` belum punya kolom sumber Instagram | Ringan |
| 11 | Post Instagram pada pilih referensi | Daftar statis sudah diganti scrape Apify per provinsi; sisa: verifikasi live dengan token asli | Ringan |
| 12 | Skrip tema sebelum tampilan pertama | Ditunda; `ThemeProvider` baru menerapkan tema setelah hidrasi | Ringan |
| 13 | `CommandDialog` di `ui/command.tsx` | Primitif tidak merender akar `Command` | Ringan |
| 14 | Catatan kaki login 4,46:1 | Di bawah ambang 4,5:1 pada tema terang | Ringan |
| 15 | Pilihan tema `system` | Tersedia di `ThemeProvider`, tetapi tombol header hanya menukar terang dan gelap | Ringan |
| 16 | Pengguna yang sudah masuk membuka `/login` | Memantul lewat `/` | Ringan |
| 17 | Footer shell tanpa atribusi lisensi | Butuh keputusan PO | Ringan |
| 18 | Metrik Analytics belum dari API | Menunggu sumber metrik; baris `post_metrics` masih dari seeder | Besar |
| 19 | Audit PO seluruh modul | Menunggu Product Owner | — |

### 5a. Rencana foto referensi HD

| Butir | Status | Bukti / keputusan |
| --- | --- | --- |
| Ukur resolusi sumber sebelum render | [ ] | Simpan `image_width`/`image_height`; target 1080×1080, 1080×1350, dan 1080×1920; tandai `low-resolution` bila skala > 1.2× |
| Pilih kandidat gambar terbesar | [ ] | Artikel memakai `og:image` resolusi penuh; Instagram memakai `displayUrl`, bukan `thumbnailUrl`; carousel memakai kandidat terbesar |
| Ambil frame video dari sumber | [ ] | Video/post video memakai frame resolusi asli, bukan preview card |
| Upscale hanya bila sumber kurang | [ ] | Lanczos + unsharp untuk kekurangan kecil; super-resolution untuk kekurangan besar; jangan upscale dua kali |
| Render dan ekspor memakai sumber hasil normalisasi | [ ] | Upscale sebelum `snapshotSlide`; simpan file baru; ekspor tetap 1080px; hindari kompresi ganda |
| Fallback dan peringatan jujur | [ ] | Tampilkan `Low-resolution source` dan `Enhance image`; jangan klaim HD jika hanya interpolasi |
| Test kualitas gambar | [ ] | 1200×675 pada 4:5 memakai upscale; sumber ≥ target tidak di-upscale; video memakai frame asli; 1:1/4:5/9:16 tetap benar |

## 6. Lingkungan

| Hal | Status | Catatan |
| --- | --- | --- |
| Aplikasi berjalan | [x] | `artisan serve` di 127.0.0.1:8010 |
| Aset Vite | [x] | Build lulus; dev server dijalankan `npm run dev` |
| Database | [x] | PostgreSQL 18.6 lewat compose simedia (`simedia-postgres`, 127.0.0.1:5432); SQLite hanya untuk test |
| Cache | [x] | PostgreSQL (`CACHE_STORE=database`, tabel `cache` & `cache_locks`); Redis dimatikan sepenuhnya; sesi dan antrean juga `database` |
| Test backend | [x] | `php artisan test --compact`: 911 lulus, 4.920 assertion. `phpunit.xml` memaksa SQLite `:memory:` dan `APP_ENV=testing` lewat `<server>`, sehingga `DB_CONNECTION=pgsql` dari shell tidak menyentuh database pengembangan |
| Worker antrean | [ ] | Tidak ada proses `queue:work`/`queue:listen` |
| Penjadwal | [ ] | `schedule:run` tidak berjalan. `routes/console.php` menjadwalkan `publications:process-scheduled` (tiap menit) dan `accounts:verify` (harian 03:00). `artisan dev` menyalakan `queue:listen` tetapi **tidak** `schedule:work`, jadi jadwal `Auto Schedule` dan verifikasi akun harian tidak berjalan tanpa proses terpisah |
| Gateway AI | [x] | 9router di `http://localhost:20128/v1`, 44 model, generasi ±1 detik |
| Image provider | [x] | Cloudflare `flux-2-dev`, keluaran 1024×1024 (persegi; template yang memotong), reference image multipart maksimal 10 MB |
| Terowongan media publik | [ ] | Instagram menarik media dari URL publik |
| Batas unggah video | [!] | `upload_max_filesize=12M` dan `post_max_size=16M`; Reels 300 MB butuh minimal 320M di runtime PHP dan batas body web server |

`composer dev` menjalankan `artisan dev`, yang menyalakan server, `queue:listen`, dan Vite sekaligus. Menjalankan `artisan serve` saja tidak menyalakan worker.

## 7. Tidak termasuk tahap ini

Peran admin dan alur peninjauan; situs publik dan SEO; panel Template dan CRUD template; Story; terbit otomatis tanpa memilih waktu; koneksi akun selain Instagram; metrik selain Instagram; pelanggan, komentar, pembayaran, pemberitahuan.

## 8. Catatan

| Hal | Isi |
| --- | --- |
| Sumber backend | `D:\Projects\narvia-v1`, hanya dibaca |
| Sumber fondasi frontend | `D:\Projects\narvia-v2\frontend`, hanya dibaca |
| Sumber modul frontend | `D:\Projects\narvia-v1-fe`, hanya dibaca |
| Sumber dokumentasi | `D:\Projects\narvia-v2\docs`, ditulis ulang |
| Folder `public/mock` | Tinggal empat berkas PNG merek; SVG contoh sudah dihapus |
| `resources/js/mock` | Sudah tidak ada; halaman membaca props dari pengendali |
| Data contoh | Seeder untuk user, tiga akun Instagram terhubung dengan avatar picsum dan provinsi dari katalog, lima konten terbit + lima draf dengan gambar picsum, lima publikasi `PUBLISHED`, dan metrik harian sejak tanggal terbit tiap pos. Template tiap konten diambil dari template akunnya. Daftar referensi (`news_items`, `instagram_posts`) kosong setelah seed |
| Alat audit visual | Playwright; artefak `.impeccable` dan `.taste-skill` diabaikan git |
| `.env` dan `.env.local` | Tidak boleh dibaca untuk dokumen, disalin, atau di-commit |
