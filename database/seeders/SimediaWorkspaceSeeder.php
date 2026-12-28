<?php

namespace Database\Seeders;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\ContentVersion;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\PublicationAttempt;
use App\Models\PublicationStateLog;
use App\Models\Schedule;
use App\Models\Template;
use App\Models\User;
use App\Services\Cache\SimediaCache;
use App\Services\Templates\DefaultTemplateCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Resets templates and content/schedule/analytics data while preserving existing admin users
 * and connected Instagram accounts, then seeds 10 Taste-crafted editorial templates and rich
 * relational Jhonlin Magazine workspace records across every module.
 */
class SimediaWorkspaceSeeder extends Seeder
{
    /** @var list<array{title: string, category: string, opening: string, source: string, type: string, aspect: string, template: string, seed: string}> */
    private const PUBLISHED_STORIES = [
        [
            'title' => 'Pelabuhan Batulicin Catat Kenaikan Arus Logistik 18 Persen di Kuartal Akhir',
            'category' => 'EKONOMI',
            'opening' => 'Aktivitas bongkar muat komoditas regional di Tanah Bumbu tumbuh signifikan seiring optimalisasi dermaga terpadu.',
            'source' => 'JhonlinMagz Desk',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-jhonlin-emerald',
            'seed' => 'batulicin-port',
        ],
        [
            'title' => 'Modernisasi Sistem Irigasi Tetes Dorong Produktivitas Petani Lahan Kering',
            'category' => 'AGRIBISNIS',
            'opening' => 'Penerapan sensor kelembapan sederhana membantu kelompok tani memangkas konsumsi air hingga 35 persen.',
            'source' => 'Redaksi Daerah',
            'type' => 'Single Image',
            'aspect' => '1/1',
            'template' => 'taste-swiss-monolith',
            'seed' => 'irigasi-tetes',
        ],
        [
            'title' => 'Potret Senja Dermaga Simpang Empat: Denyut Nadi Perdagangan Pesisir',
            'category' => 'FOTO CERITA',
            'opening' => 'Deretan kapal logistik dan perahu nelayan berbagi ruang di garis pantai Kalimantan Selatan menjelang malam.',
            'source' => 'Tim Visual JhonlinMagz',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-nocturne-cinema',
            'seed' => 'senja-dermaga',
        ],
        [
            'title' => 'Transformasi Digital Redaksi: Dari Liputan Lapangan ke Publikasi Multi-Kanal',
            'category' => 'TEKNOLOGI',
            'opening' => 'Integrasi otomasi tata letak dan analitik real-time mempercepat siklus produksi berita korporat hingga tiga kali lipat.',
            'source' => 'Divisi ICT',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-paper-broadsheet',
            'seed' => 'digital-newsroom',
        ],
        [
            'title' => 'Harga Komoditas Energi Stabil, Ekspor Regional Tetap Terjaga Menjelang Tahun Baru',
            'category' => 'INDUSTRI',
            'opening' => 'Keseimbangan pasokan dan kontrak jangka panjang menjaga kinerja distribusi tetap solid sepanjang Desember.',
            'source' => 'JhonlinMagz Ekonomi',
            'type' => 'Single Image',
            'aspect' => '1/1',
            'template' => 'taste-cobalt-dispatch',
            'seed' => 'energi-regional',
        ],
        [
            'title' => 'Pengrajin Tenun Pagatan Menjaga Motif Warisan di Tengah Tren Busana Modern',
            'category' => 'BUDAYA',
            'opening' => 'Generasi muda Tanah Bumbu mulai memadukan kain tenun tradisional dengan potongan kontemporer untuk pasar nasional.',
            'source' => 'Fitur Budaya',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-terracotta-feature',
            'seed' => 'tenun-pagatan',
        ],
        [
            'title' => 'Lima Indikator Kinerja Keselamatan Kerja yang Wajib Dipantau Setiap Shift',
            'category' => 'K3 & OPERASI',
            'opening' => 'Standar inspeksi harian dan pelaporan cepat menjadi kunci mempertahankan catatan nihil kecelakaan kerja.',
            'source' => 'HSE Bulletin',
            'type' => 'Single Image',
            'aspect' => '4/5',
            'template' => 'taste-brutalist-index',
            'seed' => 'safety-index',
        ],
        [
            'title' => 'Membedah Peta Infrastruktur Jalan Koridor Ekonomi Kalimantan Selatan 2027',
            'category' => 'ANALISIS',
            'opening' => 'Konektivitas antar kabupaten membuka peluang baru bagi distribusi hasil perkebunan dan UMKM lokal.',
            'source' => 'Riset JhonlinMagz',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-split-dossier',
            'seed' => 'koridor-kalsel',
        ],
        [
            'title' => 'Program Rehabilitasi Mangrove Pesisir Tanam 15 Ribu Bibit Bersama Warga',
            'category' => 'LINGKUNGAN',
            'opening' => 'Kolaborasi relawan perusahaan dan komunitas nelayan memperkuat sabuk hijau penahan abrasi di pesisir timur.',
            'source' => 'CSR Jhonlin Group',
            'type' => 'Single Image',
            'aspect' => '1/1',
            'template' => 'taste-botanical-calm',
            'seed' => 'mangrove-tanbu',
        ],
        [
            'title' => 'Edisi Khusus Akhir Tahun: Menatap Babak Baru Inovasi Industri Kalimantan',
            'category' => 'EDISI UTAMA',
            'opening' => 'Rangkuman pencapaian strategis, kolaborasi masyarakat, dan arah pembangunan berkelanjutan sepanjang 2026.',
            'source' => 'JhonlinMagz Flagship',
            'type' => 'Carousel',
            'aspect' => '9/16',
            'template' => 'taste-obsidian-magazine',
            'seed' => 'edisi-akhir-tahun',
        ],
        [
            'title' => 'Pelatihan Vokasi Mekanik Alat Berat Buka Peluang Karier Lulusan SMK Lokal',
            'category' => 'PENDIDIKAN',
            'opening' => 'Sebanyak 60 peserta menyelesaikan sertifikasi praktik bengkel dan siap terjun ke unit operasional regional.',
            'source' => 'CSR Pendidikan',
            'type' => 'Single Image',
            'aspect' => '4/5',
            'template' => 'taste-swiss-monolith',
            'seed' => 'vokasi-mekanik',
        ],
        [
            'title' => 'Festival Kuliner Pesisir Tanah Bumbu Sedot Ribuan Pengunjung Akhir Pekan',
            'category' => 'GAYA HIDUP',
            'opening' => 'Lebih dari 80 pelaku UMKM kuliner meramaikan ruang publik dengan sajian khas bahari dan kopi lokal.',
            'source' => 'JhonlinMagz Lifestyle',
            'type' => 'Carousel',
            'aspect' => '1/1',
            'template' => 'taste-terracotta-feature',
            'seed' => 'festival-kuliner',
        ],
    ];

    /** @var list<array{title: string, category: string, opening: string, source: string, type: string, aspect: string, template: string, seed: string}> */
    private const DRAFT_STORIES = [
        [
            'title' => 'Agenda Awal Tahun: Jadwal Pemeliharaan Fasilitas Publik & Layanan Terpadu',
            'category' => 'INFORMASI',
            'opening' => 'Panduan ringkas jam operasional layanan selama pekan pertama Januari 2027 bagi masyarakat sekitar.',
            'source' => 'Redaksi JhonlinMagz',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-jhonlin-emerald',
            'seed' => 'agenda-awal-tahun',
        ],
        [
            'title' => 'Kisah Inspiratif Ibu-Ibu Bank Sampah Desa Gunung Antasari',
            'category' => 'KOMUNITAS',
            'opening' => 'Mengubah limbah rumah tangga menjadi tabungan pendidikan anak-anak melalui pengelolaan sirkular berbasis warga.',
            'source' => 'CSR Jhonlin Group',
            'type' => 'Single Image',
            'aspect' => '4/5',
            'template' => 'taste-botanical-calm',
            'seed' => 'bank-sampah-antasari',
        ],
        [
            'title' => 'Infografis: Pertumbuhan UMKM Binaan Sektor Pangan Sepanjang 2026',
            'category' => 'DATA',
            'opening' => 'Pendampingan kemasan dan pemasaran digital mendorong peningkatan omzet rata-rata 42 persen.',
            'source' => 'Riset JhonlinMagz',
            'type' => 'Carousel',
            'aspect' => '1/1',
            'template' => 'taste-split-dossier',
            'seed' => 'umkm-pangan-2026',
        ],
        [
            'title' => 'Tips Menjaga Performa Armada Operasional Saat Curah Hujan Tinggi',
            'category' => 'OPERASIONAL',
            'opening' => 'Daftar periksa teknis harian untuk memastikan kelancaran distribusi di jalur licin dan berbukit.',
            'source' => 'HSE Bulletin',
            'type' => 'Single Image',
            'aspect' => '4/5',
            'template' => 'taste-brutalist-index',
            'seed' => 'armada-musim-hujan',
        ],
        [
            'title' => 'Di Balik Layar Pemotretan Sampul JhonlinMagz Edisi Januari 2027',
            'category' => 'REDAKSI',
            'opening' => 'Mengintip proses kolaborasi fotografer, penulis, dan desainer grafis menyiapkan sajian utama bulan depan.',
            'source' => 'Tim Visual JhonlinMagz',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-obsidian-magazine',
            'seed' => 'bts-sampul-januari',
        ],
        [
            'title' => 'Rangkuman Berita Sepekan Kalimantan Selatan Edisi Penutup Desember',
            'category' => 'SEPEKAN',
            'opening' => 'Lima sorotan peristiwa ekonomi, infrastruktur, dan sosial terpenting untuk menutup tahun 2026.',
            'source' => 'JhonlinMagz Desk',
            'type' => 'Carousel',
            'aspect' => '4/5',
            'template' => 'taste-cobalt-dispatch',
            'seed' => 'rangkuman-desember',
        ],
    ];

    public function run(): void
    {
        $user = User::query()->orderBy('id')->first();

        if (! $user instanceof User) {
            $this->command?->error('No existing admin user found. Aborting seeder.');

            return;
        }

        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            $this->command?->error('No existing Instagram account found. Aborting seeder.');

            return;
        }

        $primaryAccount = $accounts->first();

        DB::transaction(function () use ($user, $accounts, $primaryAccount): void {
            // 1. Clear all content, schedule, metric, and template tables (preserve users & instagram_accounts)
            PostMetric::query()->where('user_id', $user->id)->delete();
            PublicationStateLog::query()->delete();
            PublicationAttempt::query()->delete();
            Schedule::query()->where('user_id', $user->id)->delete();
            ContentTarget::query()->delete();
            ContentVersion::query()->delete();
            Content::query()->where('user_id', $user->id)->delete();
            Template::query()->where('user_id', $user->id)->delete();

            // 2. Seed 10 new Taste-crafted templates
            $catalog = app(DefaultTemplateCatalog::class)->all();
            foreach ($catalog as $entry) {
                $template = new Template;
                $template->forceFill([
                    'user_id' => $user->id,
                    'slug' => $entry['slug'],
                    'name' => $entry['name'],
                    'description' => $entry['description'],
                    'content_type' => $entry['content_type'],
                    'config' => $entry['config'],
                ])->save();
            }

            $user->forceFill(['default_templates_seeded_at' => now()])->save();

            // Point existing Instagram accounts to the flagship Jhonlin Editorial template
            foreach ($accounts as $acc) {
                $acc->forceFill(['template_id' => 'taste-jhonlin-emerald'])->save();
            }

            // 3. Seed 12 Published contents + schedules + attempts + state logs + 30d metrics
            $today = now('Asia/Makassar')->startOfDay();
            $publishedSchedules = [];

            foreach (self::PUBLISHED_STORIES as $idx => $story) {
                $account = $accounts[$idx % $accounts->count()];
                $publishedAt = now('Asia/Makassar')
                    ->subDays(1 + ($idx * 2))
                    ->setTime(9 + ($idx % 4) * 3, 15, 0)
                    ->utc();

                $content = $this->createContent($user, $account, $story, ContentStatus::Published, $publishedAt);

                $schedule = new Schedule;
                $schedule->forceFill([
                    'user_id' => $user->id,
                    'content_id' => $content->id,
                    'instagram_account_id' => $account->id,
                    'state' => PublicationState::Published,
                    'mode' => $idx % 3 === 0 ? 'now' : 'scheduled',
                    'scheduled_at' => $publishedAt,
                    'published_at' => $publishedAt,
                    'created_at' => $publishedAt,
                    'updated_at' => $publishedAt,
                ])->save();

                $extPostId = '1814'.str_pad((string) (200000000 + $idx * 1379), 13, '0', STR_PAD_LEFT);
                $attempt = new PublicationAttempt;
                $attempt->forceFill([
                    'schedule_id' => $schedule->id,
                    'attempt_number' => 1,
                    'state' => PublicationState::Published,
                    'external_container_id' => '1788'.str_pad((string) (900000000 + $idx * 751), 13, '0', STR_PAD_LEFT),
                    'external_post_id' => $extPostId,
                    'publication_url' => 'https://www.instagram.com/p/JhonlinMagz'.($idx + 1).'/',
                    'error' => null,
                    'created_at' => $publishedAt,
                    'updated_at' => $publishedAt,
                ])->save();

                PublicationStateLog::query()->create([
                    'schedule_id' => $schedule->id,
                    'publication_attempt_id' => $attempt->id,
                    'to_state' => PublicationState::Published->value,
                    'note' => 'Published: '.$extPostId,
                ]);

                $publishedSchedules[] = [$schedule, $idx];
            }

            // 4. Seed 6 Drafts: 4 kept waiting as unscheduled drafts (for Drafts tab + Add Drafts dialog),
            //    plus 4 upcoming PENDING schedules + 1 FAILED schedule on additional draft items so every
            //    module view (Drafts, Schedule week/month, Reports) is rich and realistic.
            foreach (self::DRAFT_STORIES as $idx => $story) {
                $account = $accounts[$idx % $accounts->count()];
                $createdAt = now('Asia/Makassar')->subHours(4 + $idx * 5)->utc();
                $content = $this->createContent($user, $account, $story, ContentStatus::Draft, $createdAt);

                // First 2 drafts stay unscheduled (waiting in Drafts & Add drafts dialog);
                // Actually keep 4 unscheduled? Let's schedule only index 4 as FAILED and keep 0..3 as waiting drafts,
                // and index 5 as PENDING tomorrow, plus create 3 dedicated scheduled items for days +2..+4.
                if ($idx === 4) {
                    $failedAt = now('Asia/Makassar')->subHours(6)->utc();
                    $sched = new Schedule;
                    $sched->forceFill([
                        'user_id' => $user->id,
                        'content_id' => $content->id,
                        'instagram_account_id' => $account->id,
                        'state' => PublicationState::Failed,
                        'mode' => 'scheduled',
                        'scheduled_at' => $failedAt,
                        'created_at' => $failedAt,
                        'updated_at' => $failedAt,
                    ])->save();

                    $attempt = new PublicationAttempt;
                    $attempt->forceFill([
                        'schedule_id' => $sched->id,
                        'attempt_number' => 1,
                        'state' => PublicationState::Failed,
                        'error' => 'Instagram API rate limit reached; retry scheduled manually.',
                        'created_at' => $failedAt,
                        'updated_at' => $failedAt,
                    ])->save();

                    PublicationStateLog::query()->create([
                        'schedule_id' => $sched->id,
                        'publication_attempt_id' => $attempt->id,
                        'to_state' => PublicationState::Failed->value,
                        'note' => 'Publication failed: rate limit.',
                    ]);
                } elseif ($idx === 5) {
                    $futureAt = now('Asia/Makassar')->addDays(1)->setTime(10, 0, 0)->utc();
                    $this->createPendingSchedule($user, $account, $content, $futureAt);
                }
            }

            // 5. Add 3 more upcoming PENDING scheduled contents for days +2, +3, +4 so the weekly calendar looks active
            $upcoming = [
                [
                    'title' => 'Kilas Ekonomi Regional: Proyeksi Sektor Logistik Awal 2027',
                    'category' => 'EKONOMI',
                    'opening' => 'Peluang pertumbuhan distribusi antar-pulau di Kalimantan Selatan memasuki kuartal pertama.',
                    'source' => 'JhonlinMagz Ekonomi',
                    'type' => 'Carousel',
                    'aspect' => '4/5',
                    'template' => 'taste-jhonlin-emerald',
                    'seed' => 'kilas-logistik-2027',
                    'days_ahead' => 2,
                    'hour' => 9,
                ],
                [
                    'title' => 'Profil Unit Kerja: Mengenal Tim Pengelola Infrastruktur Jaringan ICT',
                    'category' => 'PROFIL',
                    'opening' => 'Menjaga keandalan konektivitas lintas lokasi operasional selama 24 jam penuh.',
                    'source' => 'Divisi ICT',
                    'type' => 'Single Image',
                    'aspect' => '1/1',
                    'template' => 'taste-swiss-monolith',
                    'seed' => 'tim-jaringan-ict',
                    'days_ahead' => 3,
                    'hour' => 14,
                ],
                [
                    'title' => 'Panduan Keselamatan Berkendara Jarak Jauh Selama Musim Hujan',
                    'category' => 'EDUKASI',
                    'opening' => 'Lima langkah praktis memastikan visibilitas dan pengereman optimal di jalur antar-kota.',
                    'source' => 'HSE Bulletin',
                    'type' => 'Carousel',
                    'aspect' => '4/5',
                    'template' => 'taste-paper-broadsheet',
                    'seed' => 'panduan-berkendara',
                    'days_ahead' => 4,
                    'hour' => 16,
                ],
            ];

            foreach ($upcoming as $item) {
                $content = $this->createContent($user, $primaryAccount, $item, ContentStatus::Draft, now()->utc());
                $futureAt = now('Asia/Makassar')->addDays($item['days_ahead'])->setTime($item['hour'], 0, 0)->utc();
                $this->createPendingSchedule($user, $primaryAccount, $content, $futureAt);
            }

            // 6. Seed 30-day daily post_metrics for all 12 published posts
            $todayStr = $today->toDateString();
            $windowStart = $today->copy()->subDays(29)->toDateString();

            foreach ($publishedSchedules as [$schedule, $idx]) {
                $seed = $idx + 1;
                $pubDate = $schedule->published_at
                    ? Carbon::parse($schedule->published_at)->timezone('Asia/Makassar')->toDateString()
                    : $windowStart;
                $firstDay = $pubDate < $windowStart ? $windowStart : $pubDate;

                for ($d = Carbon::parse($firstDay, 'Asia/Makassar'); $d->toDateString() <= $todayStr; $d->addDay()) {
                    $dayOffset = (int) Carbon::parse($todayStr, 'Asia/Makassar')->diffInDays($d);
                    $wave = 0.45 + 0.55 * sin(($dayOffset + $seed * 2.3) / 2.8);

                    $metric = new PostMetric;
                    $metric->forceFill([
                        'user_id' => $user->id,
                        'content_id' => $schedule->content_id,
                        'instagram_account_id' => $schedule->instagram_account_id,
                        'date' => $d->toDateString(),
                        'views' => (int) round(1200 + 4800 * $wave * (1 + ($seed % 4) * 0.25)),
                        'likes' => (int) round(75 + 210 * $wave * (1 + ($seed % 3) * 0.3)),
                        'comments' => (int) round(8 + 22 * $wave),
                    ])->save();
                }
            }
        });

        $cache = app(SimediaCache::class);
        $cache->forgetTemplates($user->id);
        $cache->forgetAnalytics($user->id);
        $cache->bumpSyncVersion($user->id);
        $this->command?->info('SimediaWorkspaceSeeder completed: 10 Taste templates + 21 contents + schedules + 30d analytics metrics.');
    }

    /**
     * @param  array{title: string, category: string, opening: string, source: string, type: string, aspect: string, template: string, seed: string}  $story
     */
    private function createContent(
        User $user,
        InstagramAccount $account,
        array $story,
        ContentStatus $status,
        Carbon $timestamp,
    ): Content {
        $isCarousel = $story['type'] === 'Carousel';
        $slides = $isCarousel ? 3 : 1;
        $aspect = ContentAspect::from($story['aspect']);
        $slideUrls = array_map(
            fn (int $i): string => $this->picsumUrl($story['seed'].'-'.$i, $aspect),
            range(0, $slides - 1),
        );

        $content = new Content;
        $content->forceFill([
            'user_id' => $user->id,
            'title' => $story['title'],
            'content_type' => ContentType::from($story['type']),
            'aspect' => $aspect,
            'status' => $status,
            'news_source' => $story['source'],
            'media_url' => $slideUrls[0],
            'draft_ready_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ])->save();

        $version = $content->versions()->create([
            'label' => 'Versi Redaksi #1',
            'source' => VersionSource::User,
            'headline' => $story['title'],
            'caption' => $story['opening']."\n\nBaca liputan selengkapnya di Jhonlin Magazine.",
            'hashtags' => ['#JhonlinMagz', '#KalimantanSelatan', '#TanahBumbu', '#simedia'],
            'supporting_text' => $story['opening'],
            'cover_category' => $story['category'],
            'cover_handle' => '@'.ltrim((string) $account->username, '@'),
            'slide_headlines' => $isCarousel
                ? [$story['title'], 'Poin Utama Liputan', 'Simpan & Bagikan Informasi Ini']
                : null,
            'slide_bodies' => $isCarousel
                ? [
                    $story['opening'],
                    'Redaksi menghimpun data lapangan dan tanggapan langsung dari para pemangku kepentingan di Tanah Bumbu.',
                    'Ikuti terus pembaruan resmi dari Jhonlin Magazine untuk berita ekonomi, industri, dan komunitas regional.',
                ]
                : null,
            'slide_media_urls' => $isCarousel ? $slideUrls : null,
            'user_edited' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $content->forceFill(['selected_version_id' => $version->id])->save();

        $content->targets()->create([
            'instagram_account_id' => $account->id,
            'template_id' => $story['template'],
            'media_urls' => $slideUrls,
            'rendered_media_urls' => $slideUrls,
        ]);

        return $content;
    }

    private function createPendingSchedule(User $user, InstagramAccount $account, Content $content, Carbon $scheduledAt): void
    {
        $sched = new Schedule;
        $sched->forceFill([
            'user_id' => $user->id,
            'content_id' => $content->id,
            'instagram_account_id' => $account->id,
            'state' => PublicationState::Pending,
            'mode' => 'scheduled',
            'scheduled_at' => $scheduledAt,
            'created_at' => now()->utc(),
            'updated_at' => now()->utc(),
        ])->save();

        $attempt = new PublicationAttempt;
        $attempt->forceFill([
            'schedule_id' => $sched->id,
            'attempt_number' => 1,
            'state' => PublicationState::Pending,
        ])->save();

        PublicationStateLog::query()->create([
            'schedule_id' => $sched->id,
            'publication_attempt_id' => $attempt->id,
            'to_state' => PublicationState::Pending->value,
            'note' => 'Scheduled for '.$scheduledAt->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA.',
        ]);
    }

    private function picsumUrl(string $seed, ContentAspect $aspect): string
    {
        [$w, $h] = match ($aspect->value) {
            '1/1' => [1080, 1080],
            '9/16' => [1080, 1920],
            default => [1080, 1350],
        };

        return sprintf('https://picsum.photos/seed/%s/%d/%d', rawurlencode($seed), $w, $h);
    }
}
