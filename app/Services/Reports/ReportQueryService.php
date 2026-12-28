<?php

namespace App\Services\Reports;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\Template;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Relational query builder for all five simedia PDF reports.
 *
 * Every report joins multiple PostgreSQL tables (users, instagram_accounts, templates, contents,
 * content_versions, content_targets, schedules, publication_attempts, publication_state_logs,
 * post_metrics) so the on-screen preview and exported PDF always show identical numbers.
 */
class ReportQueryService
{
    public const TYPES = ['accounts', 'templates', 'contents', 'schedules', 'analytics'];

    /**
     * @param  array{date_from?: ?string, date_to?: ?string, account_id?: ?int, status?: ?string}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function allReports(User $user, array $filters = [], string $locale = 'id'): array
    {
        return array_map(
            fn (string $type): array => $this->build($type, $user, $filters, $locale),
            self::TYPES,
        );
    }

    /**
     * @param  array{date_from?: ?string, date_to?: ?string, account_id?: ?int, status?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function build(string $type, User $user, array $filters = [], string $locale = 'id'): array
    {
        $isEn = $locale === 'en';

        return match ($type) {
            'accounts' => $this->accountsReport($user, $filters, $isEn),
            'templates' => $this->templatesReport($user, $filters, $isEn),
            'contents' => $this->contentsReport($user, $filters, $isEn),
            'schedules' => $this->schedulesReport($user, $filters, $isEn),
            'analytics' => $this->analyticsReport($user, $filters, $isEn),
            default => abort(404),
        };
    }

    /**
     * Report 1: Akun Instagram (instagram_accounts + users + templates + content_targets + schedules + post_metrics).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function accountsReport(User $user, array $filters, bool $isEn = false): array
    {
        $templatesBySlug = Template::query()
            ->where('user_id', $user->id)
            ->pluck('name', 'slug');

        $query = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->orderBy('username');

        if (! empty($filters['account_id'])) {
            $query->where('id', (int) $filters['account_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        $accounts = $query->get();
        $accountIds = $accounts->pluck('id')->all();

        $contentCounts = ContentTarget::query()
            ->whereIn('instagram_account_id', $accountIds)
            ->select('instagram_account_id', DB::raw('COUNT(DISTINCT content_id) as total'))
            ->groupBy('instagram_account_id')
            ->pluck('total', 'instagram_account_id');

        $publishedCounts = Schedule::query()
            ->where('user_id', $user->id)
            ->whereIn('instagram_account_id', $accountIds)
            ->where('state', PublicationState::Published->value)
            ->select('instagram_account_id', DB::raw('COUNT(*) as total'))
            ->groupBy('instagram_account_id')
            ->pluck('total', 'instagram_account_id');

        $viewsByAccount = PostMetric::query()
            ->where('user_id', $user->id)
            ->whereIn('instagram_account_id', $accountIds)
            ->select('instagram_account_id', DB::raw('COALESCE(SUM(views), 0) as total_views'))
            ->groupBy('instagram_account_id')
            ->pluck('total_views', 'instagram_account_id');

        $rows = $accounts->map(function (InstagramAccount $acc) use ($user, $templatesBySlug, $contentCounts, $publishedCounts, $viewsByAccount, $isEn): array {
            $slug = (string) ($acc->template_id ?? '');

            return [
                'handle' => $acc->username ? '@'.ltrim($acc->username, '@') : '#'.$acc->id,
                'operator' => $user->name,
                'location' => $acc->location ?: ($isEn ? 'National' : 'Nasional'),
                'template' => $slug !== '' ? ($templatesBySlug[$slug] ?? $slug) : '—',
                'status' => strtoupper((string) $acc->status),
                'verified_at' => $acc->last_verified_at
                    ? Carbon::parse($acc->last_verified_at)->timezone('Asia/Makassar')->format('d/m/Y H:i')
                    : ($isEn ? 'Not verified' : 'Belum diverifikasi'),
                'contents_count' => (int) ($contentCounts[$acc->id] ?? 0),
                'published_count' => (int) ($publishedCounts[$acc->id] ?? 0),
                'total_views' => (int) ($viewsByAccount[$acc->id] ?? 0),
            ];
        })->values()->all();

        $connected = $accounts->where('status', 'connected')->count();

        return [
            'key' => 'accounts',
            'code' => 'RPT-01',
            'title' => $isEn ? 'Instagram Accounts Report' : 'Laporan Akun Instagram',
            'subtitle' => $isEn
                ? 'Connected Instagram accounts, default templates, verification status, plus content and views summary per account.'
                : 'Daftar akun Instagram terhubung, templat bawaan, status verifikasi, serta rekap konten dan tayangan per akun.',
            'relations' => 'instagram_accounts · users · templates · content_targets · schedules · post_metrics',
            'table_count' => 6,
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => $isEn ? 'Total Accounts' : 'Total Akun', 'value' => (string) count($rows)],
                ['label' => $isEn ? 'Active Connected' : 'Terhubung Aktif', 'value' => (string) $connected],
                ['label' => $isEn ? 'Linked Content' : 'Konten Tertaut', 'value' => number_format((int) array_sum(array_column($rows, 'contents_count')))],
                ['label' => $isEn ? 'Total Published' : 'Total Terbit', 'value' => number_format((int) array_sum(array_column($rows, 'published_count')))],
            ],
            'columns' => [
                ['key' => 'handle', 'label' => $isEn ? 'Instagram Account' : 'Akun Instagram'],
                ['key' => 'operator', 'label' => 'Operator'],
                ['key' => 'location', 'label' => $isEn ? 'Region' : 'Wilayah'],
                ['key' => 'template', 'label' => $isEn ? 'Default Template' : 'Template Default'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'verified_at', 'label' => $isEn ? 'Last Verified' : 'Verifikasi Terakhir'],
                ['key' => 'contents_count', 'label' => $isEn ? 'Content' : 'Konten', 'align' => 'right'],
                ['key' => 'published_count', 'label' => $isEn ? 'Published' : 'Terbit', 'align' => 'right'],
                ['key' => 'total_views', 'label' => 'Views', 'align' => 'right'],
            ],
            'rows' => $rows,
            'meta' => $this->buildMeta($user, $filters, $isEn),
        ];
    }

    /**
     * Report 2: Template Visual (templates + users + instagram_accounts + content_targets + contents).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function templatesReport(User $user, array $filters, bool $isEn = false): array
    {
        $query = Template::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at');

        $this->applyDateRange($query, 'created_at', $filters);

        $templates = $query->get();

        $accountsByTemplate = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->whereNotNull('template_id')
            ->get()
            ->groupBy('template_id');

        $usageByTemplate = ContentTarget::query()
            ->join('contents', 'contents.id', '=', 'content_targets.content_id')
            ->where('contents.user_id', $user->id)
            ->whereNotNull('content_targets.template_id')
            ->select(
                'content_targets.template_id',
                DB::raw('COUNT(DISTINCT content_targets.content_id) as total_contents'),
                DB::raw("SUM(CASE WHEN contents.status = 'Published' THEN 1 ELSE 0 END) as published_contents"),
            )
            ->groupBy('content_targets.template_id')
            ->get()
            ->keyBy('template_id');

        $rows = $templates->map(function (Template $tpl) use ($user, $accountsByTemplate, $usageByTemplate): array {
            $cfg = is_array($tpl->config) ? $tpl->config : [];
            $designMode = ($cfg['designMode'] ?? 'shared') === 'per-role' ? 'Per-slide' : 'Shared';
            $linkedAccounts = $accountsByTemplate->get($tpl->slug, collect())
                ->map(fn (InstagramAccount $a) => '@'.ltrim((string) $a->username, '@'))
                ->implode(', ');
            $usage = $usageByTemplate->get($tpl->slug);

            return [
                'name' => $tpl->name,
                'slug' => $tpl->slug,
                'content_type' => $tpl->content_type ?: 'Carousel',
                'design_mode' => $designMode,
                'operator' => $user->name,
                'accounts' => $linkedAccounts !== '' ? $linkedAccounts : '—',
                'contents_used' => (int) ($usage->total_contents ?? 0),
                'published_used' => (int) ($usage->published_contents ?? 0),
                'updated_at' => $tpl->updated_at
                    ? $tpl->updated_at->timezone('Asia/Makassar')->format('d/m/Y')
                    : '—',
            ];
        })->values()->all();

        $customCount = $templates->filter(fn (Template $t) => str_starts_with($t->slug, 'custom-'))->count();
        $linkedAccountsCount = $accountsByTemplate->flatten()->count();

        return [
            'key' => 'templates',
            'code' => 'RPT-02',
            'title' => $isEn ? 'Visual Templates Report' : 'Laporan Template Visual',
            'subtitle' => $isEn
                ? 'Inventory of 1080 px canvas templates along with linked Instagram accounts and content usage statistics.'
                : 'Inventaris templat kanvas 1080 px beserta relasi akun Instagram pemakai dan statistik penggunaannya pada konten.',
            'relations' => 'templates · users · instagram_accounts · content_targets · contents',
            'table_count' => 5,
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => $isEn ? 'Total Templates' : 'Total Template', 'value' => (string) count($rows)],
                ['label' => $isEn ? 'Custom Templates' : 'Template Kustom', 'value' => (string) $customCount],
                ['label' => $isEn ? 'Linked Accounts' : 'Akun Tertaut', 'value' => (string) $linkedAccountsCount],
                ['label' => $isEn ? 'Used in Content' : 'Dipakai di Konten', 'value' => number_format((int) array_sum(array_column($rows, 'contents_used')))],
            ],
            'columns' => [
                ['key' => 'name', 'label' => $isEn ? 'Template Name' : 'Nama Template'],
                ['key' => 'content_type', 'label' => $isEn ? 'Type' : 'Tipe'],
                ['key' => 'design_mode', 'label' => 'Mode'],
                ['key' => 'operator', 'label' => $isEn ? 'Owner' : 'Pemilik'],
                ['key' => 'accounts', 'label' => $isEn ? 'Using Accounts' : 'Akun Pemakai'],
                ['key' => 'contents_used', 'label' => $isEn ? 'Content' : 'Konten', 'align' => 'right'],
                ['key' => 'published_used', 'label' => $isEn ? 'Published' : 'Terbit', 'align' => 'right'],
                ['key' => 'updated_at', 'label' => $isEn ? 'Updated' : 'Diperbarui'],
            ],
            'rows' => $rows,
            'meta' => $this->buildMeta($user, $filters, $isEn),
        ];
    }

    /**
     * Report 3: Konten & Versi (contents + users + content_versions + content_targets + instagram_accounts + templates).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function contentsReport(User $user, array $filters, bool $isEn = false): array
    {
        $templatesBySlug = Template::query()
            ->where('user_id', $user->id)
            ->pluck('name', 'slug');

        $query = Content::query()
            ->where('user_id', $user->id)
            ->with(['selectedVersion', 'targets.instagramAccount'])
            ->withCount('versions')
            ->orderByDesc('created_at');

        $this->applyDateRange($query, 'created_at', $filters);

        if (! empty($filters['account_id'])) {
            $accId = (int) $filters['account_id'];
            $query->whereHas('targets', fn ($q) => $q->where('instagram_account_id', $accId));
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        $contents = $query->limit(250)->get();

        $rows = $contents->map(function (Content $c) use ($user, $templatesBySlug): array {
            $target = $c->targets->first();
            $handle = $target?->instagramAccount?->username
                ? '@'.ltrim($target->instagramAccount->username, '@')
                : '—';
            $tplSlug = (string) ($target?->template_id ?? '');
            $tplName = $tplSlug !== '' ? ($templatesBySlug[$tplSlug] ?? $tplSlug) : '—';
            $statusVal = $c->status instanceof ContentStatus ? $c->status->value : (string) $c->status;
            $typeVal = is_object($c->content_type) && property_exists($c->content_type, 'value')
                ? (string) $c->content_type->value
                : (string) $c->content_type;
            $aspectVal = is_object($c->aspect) && property_exists($c->aspect, 'value')
                ? (string) $c->aspect->value
                : (string) $c->aspect;

            return [
                'created_at' => $c->created_at->timezone('Asia/Makassar')->format('d/m/Y'),
                'title' => $c->title,
                'content_type' => $typeVal.' ('.$aspectVal.')',
                'account' => $handle,
                'template' => $tplName,
                'news_source' => $c->news_source ?: 'Manual',
                'versions_count' => (int) $c->versions_count,
                'operator' => $user->name,
                'status' => $statusVal,
            ];
        })->values()->all();

        $published = $contents->filter(fn (Content $c) => ($c->status instanceof ContentStatus ? $c->status->value : (string) $c->status) === 'Published')->count();
        $draft = count($rows) - $published;
        $totalVersions = (int) array_sum(array_column($rows, 'versions_count'));

        return [
            'key' => 'contents',
            'code' => 'RPT-03',
            'title' => $isEn ? 'Content & Versions Report' : 'Laporan Konten & Versi',
            'subtitle' => $isEn
                ? 'Content production summary, news sources, target accounts, templates used, AI/User version history, and status.'
                : 'Rekap produksi konten, sumber berita, akun tujuan, templat yang digunakan, riwayat versi teks AI/User, dan status.',
            'relations' => 'contents · users · content_versions · content_targets · instagram_accounts · templates',
            'table_count' => 6,
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => $isEn ? 'Total Content' : 'Total Konten', 'value' => (string) count($rows)],
                ['label' => $isEn ? 'Draft Status' : 'Status Draft', 'value' => (string) $draft],
                ['label' => $isEn ? 'Published Status' : 'Status Published', 'value' => (string) $published],
                ['label' => $isEn ? 'Total Text Versions' : 'Total Versi Teks', 'value' => number_format($totalVersions)],
            ],
            'columns' => [
                ['key' => 'created_at', 'label' => $isEn ? 'Date' : 'Tanggal'],
                ['key' => 'title', 'label' => $isEn ? 'Content Title' : 'Judul Konten'],
                ['key' => 'content_type', 'label' => 'Format'],
                ['key' => 'account', 'label' => $isEn ? 'Target Account' : 'Akun Tujuan'],
                ['key' => 'template', 'label' => 'Template'],
                ['key' => 'news_source', 'label' => $isEn ? 'News Source' : 'Sumber Berita'],
                ['key' => 'versions_count', 'label' => $isEn ? 'Versions' : 'Versi', 'align' => 'right'],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'meta' => $this->buildMeta($user, $filters, $isEn),
        ];
    }

    /**
     * Report 4: Jadwal & Publikasi (schedules + contents + content_versions + instagram_accounts + publication_attempts + users).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function schedulesReport(User $user, array $filters, bool $isEn = false): array
    {
        $query = Schedule::query()
            ->where('user_id', $user->id)
            ->with(['content', 'instagramAccount', 'latestAttempt'])
            ->withCount('attempts')
            ->orderByDesc('scheduled_at')
            ->orderByDesc('created_at');

        $this->applyDateRange($query, 'created_at', $filters);

        if (! empty($filters['account_id'])) {
            $query->where('instagram_account_id', (int) $filters['account_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('state', (string) $filters['status']);
        }

        $schedules = $query->limit(250)->get();

        $rows = $schedules->map(function (Schedule $s) use ($user, $isEn): array {
            $state = $s->state instanceof PublicationState ? $s->state->value : (string) $s->state;
            $time = $s->scheduled_at ?? $s->created_at;
            $handle = $s->instagramAccount?->username
                ? '@'.ltrim($s->instagramAccount->username, '@')
                : '—';

            return [
                'scheduled_at' => $time ? $time->timezone('Asia/Makassar')->format('d/m/Y H:i') : '—',
                'content_title' => $s->content?->title ?? ($isEn ? '(Deleted content)' : '(Konten dihapus)'),
                'account' => $handle,
                'mode' => $s->mode ?: 'scheduled',
                'state' => $state,
                'attempts_count' => (int) $s->attempts_count,
                'post_id' => $s->latestAttempt?->external_post_id ?: '—',
                'operator' => $user->name,
            ];
        })->values()->all();

        $countState = fn (string $st): int => count(array_filter($rows, fn ($r) => $r['state'] === $st));

        return [
            'key' => 'schedules',
            'code' => 'RPT-04',
            'title' => $isEn ? 'Schedule & Publications Report' : 'Laporan Jadwal & Publikasi',
            'subtitle' => $isEn
                ? 'Instagram publishing schedule (WITA), queue status, delivery attempt count, and published post IDs.'
                : 'Daftar jadwal tayang Instagram (WITA), status antrean, jumlah percobaan pengiriman, dan ID pos terbit.',
            'relations' => 'schedules · contents · content_versions · instagram_accounts · publication_attempts · users',
            'table_count' => 6,
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => $isEn ? 'Total Schedules' : 'Total Jadwal', 'value' => (string) count($rows)],
                ['label' => $isEn ? 'Pending (PENDING)' : 'Menunggu (PENDING)', 'value' => (string) $countState('PENDING')],
                ['label' => $isEn ? 'Published (PUBLISHED)' : 'Terbit (PUBLISHED)', 'value' => (string) $countState('PUBLISHED')],
                ['label' => $isEn ? 'Failed / Cancelled' : 'Gagal / Batal', 'value' => (string) ($countState('FAILED') + $countState('CANCELLED'))],
            ],
            'columns' => [
                ['key' => 'scheduled_at', 'label' => $isEn ? 'Time (WITA)' : 'Waktu (WITA)'],
                ['key' => 'content_title', 'label' => $isEn ? 'Content Title' : 'Judul Konten'],
                ['key' => 'account', 'label' => $isEn ? 'Target Account' : 'Akun Tujuan'],
                ['key' => 'mode', 'label' => 'Mode'],
                ['key' => 'state', 'label' => 'Status'],
                ['key' => 'attempts_count', 'label' => $isEn ? 'Attempts' : 'Percobaan', 'align' => 'right'],
                ['key' => 'post_id', 'label' => $isEn ? 'IG Post ID' : 'ID Pos IG'],
                ['key' => 'operator', 'label' => 'Operator'],
            ],
            'rows' => $rows,
            'meta' => $this->buildMeta($user, $filters, $isEn),
        ];
    }

    /**
     * Report 5: Analitik & Kinerja Konten (post_metrics + contents + instagram_accounts + schedules + publication_attempts + users).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function analyticsReport(User $user, array $filters, bool $isEn = false): array
    {
        $query = PostMetric::query()
            ->where('post_metrics.user_id', $user->id)
            ->leftJoin('contents', 'contents.id', '=', 'post_metrics.content_id')
            ->leftJoin('instagram_accounts', 'instagram_accounts.id', '=', 'post_metrics.instagram_account_id')
            ->select([
                'post_metrics.id',
                'post_metrics.date',
                'post_metrics.content_id',
                'post_metrics.likes',
                'post_metrics.comments',
                'post_metrics.views',
                'contents.title as content_title',
                'contents.content_type as content_type',
                'instagram_accounts.username as account_username',
            ])
            ->orderByDesc('post_metrics.date')
            ->orderByDesc('post_metrics.views');

        $this->applyDateRange($query, 'post_metrics.date', $filters);

        if (! empty($filters['account_id'])) {
            $query->where('post_metrics.instagram_account_id', (int) $filters['account_id']);
        }

        $metrics = $query->limit(250)->get();

        $rows = $metrics->map(function ($m) use ($user): array {
            $views = (int) $m->views;
            $likes = (int) $m->likes;
            $comments = (int) $m->comments;
            $er = $views > 0 ? number_format((($likes + $comments) / $views) * 100, 2).'%' : '0.00%';

            return [
                'date' => Carbon::parse($m->date)->format('d/m/Y'),
                'content_title' => $m->content_title ?: '(Konten #'.$m->content_id.')',
                'content_type' => $m->content_type ?: '—',
                'account' => $m->account_username ? '@'.ltrim($m->account_username, '@') : '—',
                'views' => $views,
                'likes' => $likes,
                'comments' => $comments,
                'engagement_rate' => $er,
                'operator' => $user->name,
            ];
        })->values()->all();

        $totalViews = (int) array_sum(array_column($rows, 'views'));
        $totalLikes = (int) array_sum(array_column($rows, 'likes'));
        $totalComments = (int) array_sum(array_column($rows, 'comments'));
        $avgEr = $totalViews > 0 ? number_format((($totalLikes + $totalComments) / $totalViews) * 100, 2).'%' : '0.00%';

        return [
            'key' => 'analytics',
            'code' => 'RPT-05',
            'title' => $isEn ? 'Analytics & Performance Report' : 'Laporan Analitik & Kinerja',
            'subtitle' => $isEn
                ? 'Daily views, likes, comments, and engagement rate summary for published Instagram posts.'
                : 'Rekap capaian tayangan, tanda suka, komentar, dan rasio interaksi harian per konten Instagram yang telah terbit.',
            'relations' => 'post_metrics · contents · instagram_accounts · schedules · publication_attempts · users',
            'table_count' => 6,
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => 'Total Views', 'value' => number_format($totalViews)],
                ['label' => 'Total Likes', 'value' => number_format($totalLikes)],
                ['label' => 'Total Comments', 'value' => number_format($totalComments)],
                ['label' => 'Engagement Rate', 'value' => $avgEr],
            ],
            'columns' => [
                ['key' => 'date', 'label' => $isEn ? 'Date' : 'Tanggal'],
                ['key' => 'content_title', 'label' => $isEn ? 'Content Title' : 'Judul Konten'],
                ['key' => 'content_type', 'label' => 'Format'],
                ['key' => 'account', 'label' => $isEn ? 'IG Account' : 'Akun IG'],
                ['key' => 'views', 'label' => 'Views', 'align' => 'right'],
                ['key' => 'likes', 'label' => 'Likes', 'align' => 'right'],
                ['key' => 'comments', 'label' => 'Comments', 'align' => 'right'],
                ['key' => 'engagement_rate', 'label' => 'ER (%)', 'align' => 'right'],
            ],
            'rows' => $rows,
            'meta' => $this->buildMeta($user, $filters, $isEn),
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDateRange($query, string $column, array $filters): void
    {
        if (! empty($filters['date_from'])) {
            $query->whereDate($column, '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate($column, '<=', (string) $filters['date_to']);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    private function buildMeta(User $user, array $filters, bool $isEn = false): array
    {
        $from = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'])->format('d/m/Y')
            : ($isEn ? 'All' : 'Semua');
        $to = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'])->format('d/m/Y')
            : ($isEn ? 'Now' : 'Sekarang');
        $period = (! empty($filters['date_from']) || ! empty($filters['date_to']))
            ? "{$from} – {$to}"
            : ($isEn ? 'All periods' : 'Semua Periode');

        $accountLabel = $isEn ? 'All accounts' : 'Semua Akun';
        if (! empty($filters['account_id'])) {
            $acc = InstagramAccount::query()->where('user_id', $user->id)->find((int) $filters['account_id']);
            if ($acc !== null && $acc->username) {
                $accountLabel = '@'.ltrim($acc->username, '@');
            }
        }

        return [
            'period' => $period,
            'account' => $accountLabel,
            'printed_at' => now('Asia/Makassar')->format('d/m/Y H:i').' WITA',
            'operator' => $user->name,
        ];
    }
}
