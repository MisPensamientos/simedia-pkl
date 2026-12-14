<?php

namespace App\Services\Analytics;

use App\Models\InstagramAccount;
use App\Models\InstagramAccountDailyInsight;
use App\Models\InstagramAccountMedia;
use App\Models\PublicationAttempt;
use App\Models\User;
use App\Services\Composio\AccountAvatarMirror;
use App\Services\Composio\ComposioClient;
use App\Services\Composio\ComposioUserIdResolver;
use App\Support\AppTimezone;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Syncs live Instagram account profile stats, account-level insights, and organic media feed
 * directly from Instagram Graph API via Composio — including posts published outside simedia.
 */
class AccountInstagramSyncService
{
    private const MEDIA_INSIGHTS_COOLDOWN_MINUTES = 1;

    private const MEDIA_METRICS = ['views', 'likes', 'comments', 'reach', 'saved', 'shares'];

    private const TOTAL_INSIGHT_METRICS = [
        'views',
        'likes',
        'comments',
        'shares',
        'saves',
        'total_interactions',
        'accounts_engaged',
    ];

    private const TIME_SERIES_METRICS = ['reach', 'follower_count'];

    public function __construct(
        private readonly ComposioClient $composio,
        private readonly ComposioUserIdResolver $userIds,
        private readonly ?AccountAvatarMirror $avatars = null,
    ) {}

    /**
     * @return array{accounts_synced: int, media_synced: int, skipped: int, cooldown: int, warnings: list<string>}
     */
    public function sync(User $user, ?int $accountId = null, ?int $mediaLimit = null): array
    {
        $accountsSynced = 0;
        $mediaSynced = 0;
        $skipped = 0;
        $cooldown = 0;
        $warnings = [];

        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->when($accountId !== null, fn ($query) => $query->where('id', $accountId))
            ->orderBy('id')
            ->get();

        $limit = $mediaLimit ?? ($accountId !== null ? 25 : 10);

        foreach ($accounts as $account) {
            if (! $account->isConnected() || trim((string) $account->connected_account_id) === '') {
                $skipped++;

                continue;
            }

            $result = $this->syncAccount($user, $account, $limit);
            $accountsSynced += $result['synced'] ? 1 : 0;
            $mediaSynced += $result['media_synced'];
            $cooldown += $result['cooldown'];

            foreach ($result['warnings'] as $warning) {
                $warnings[] = $warning;
            }
        }

        return [
            'accounts_synced' => $accountsSynced,
            'media_synced' => $mediaSynced,
            'skipped' => $skipped,
            'cooldown' => $cooldown,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{synced: bool, media_synced: int, cooldown: int, warnings: list<string>}
     */
    private function syncAccount(User $user, InstagramAccount $account, int $mediaLimit): array
    {
        $warnings = [];
        $mediaSynced = 0;
        $cooldown = 0;
        $syncedAny = false;

        $composioUserId = $this->userIds->forUser($user);
        $connectedAccountId = (string) $account->connected_account_id;
        $igUserId = trim((string) $account->ig_user_id) !== '' ? (string) $account->ig_user_id : 'me';

        $accountUpdates = [];

        // 1. Profile snapshot (`ig_user_id = 'me'` is required by Meta for followers_count/follows_count).
        $previousLocalAvatar = null;

        try {
            $info = $this->composio->getUserInfo(
                'me',
                ['id', 'username', 'name', 'profile_picture_url', 'followers_count', 'follows_count', 'media_count'],
                $connectedAccountId,
                $composioUserId,
            );
            $data = (array) ($info['data'] ?? []);

            if (is_numeric($data['followers_count'] ?? null)) {
                $accountUpdates['followers_count'] = (int) $data['followers_count'];
            }

            if (is_numeric($data['follows_count'] ?? null)) {
                $accountUpdates['follows_count'] = (int) $data['follows_count'];
            }

            if (is_numeric($data['media_count'] ?? null)) {
                $accountUpdates['media_count'] = (int) $data['media_count'];
            }

            if (trim((string) $account->ig_user_id) === '' && is_string($data['id'] ?? null) && $data['id'] !== '') {
                $accountUpdates['ig_user_id'] = $data['id'];
                $igUserId = $data['id'];
            }

            $incomingAvatar = is_string($data['profile_picture_url'] ?? null)
                ? trim($data['profile_picture_url'])
                : '';

            if ($incomingAvatar !== '') {
                $mirroredAvatar = ($this->avatars ?? new AccountAvatarMirror)->mirror($incomingAvatar);

                if ($mirroredAvatar !== null) {
                    $existingAvatar = (string) ($account->profile_picture_url ?? '');
                    if (
                        $existingAvatar !== ''
                        && $existingAvatar !== $mirroredAvatar
                        && str_starts_with($existingAvatar, '/storage/avatars/')
                    ) {
                        $previousLocalAvatar = ltrim(substr($existingAvatar, strlen('/storage/')), '/');
                    }

                    $accountUpdates['profile_picture_url'] = $mirroredAvatar;
                }
            }

            $syncedAny = true;
        } catch (Throwable $exception) {
            $warnings[] = "@{$account->username} profile: {$exception->getMessage()}";
        }

        // 2. Account-level daily time-series insights (reach, follower_count) over the last 29 days.
        $now = AppTimezone::now();
        $since = $now->copy()->subDays(29)->startOfDay()->timestamp;
        $until = $now->timestamp;
        $summary = is_array($account->insights_summary) ? $account->insights_summary : [];
        $summary['period_days'] = 30;

        try {
            $seriesResult = $this->composio->getUserInsights(
                $igUserId,
                self::TIME_SERIES_METRICS,
                $connectedAccountId,
                $composioUserId,
                period: 'day',
                metricType: 'time_series',
                since: $since,
                until: $until,
            );

            $reachTotal = $this->storeDailyInsights($user, $account, (array) ($seriesResult['data'] ?? []));

            if ($reachTotal !== null) {
                $summary['reach'] = $reachTotal;
            }

            $syncedAny = true;
        } catch (Throwable $exception) {
            $warnings[] = "@{$account->username} daily insights: {$exception->getMessage()}";
        }

        // 3. Account-level 30-day total insights (views, likes, comments, shares, saves, interactions).
        try {
            $totalsResult = $this->composio->getUserInsights(
                $igUserId,
                self::TOTAL_INSIGHT_METRICS,
                $connectedAccountId,
                $composioUserId,
                period: 'day',
                metricType: 'total_value',
                since: $since,
                until: $until,
            );

            foreach ((array) (($totalsResult['data'] ?? [])['data'] ?? []) as $metric) {
                if (! is_array($metric)) {
                    continue;
                }

                $name = (string) ($metric['name'] ?? '');
                $value = $metric['total_value']['value'] ?? null;

                if ($name !== '' && is_numeric($value)) {
                    $summary[$name] = (int) $value;
                }
            }

            $syncedAny = true;
        } catch (Throwable $exception) {
            $warnings[] = "@{$account->username} insights summary: {$exception->getMessage()}";
        }

        // 4. Organic & simedia Instagram media feed + per-media insights.
        try {
            $mediaResult = $this->composio->getIgUserMedia(
                $igUserId,
                $connectedAccountId,
                $composioUserId,
                limit: $mediaLimit,
            );
            $items = (array) (($mediaResult['data'] ?? [])['data'] ?? []);
            $knownContentIds = $this->knownContentIdsForAccount($account);

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $externalId = trim((string) ($item['id'] ?? ''));

                if ($externalId === '') {
                    continue;
                }

                $existing = InstagramAccountMedia::query()
                    ->where('instagram_account_id', $account->id)
                    ->where('external_media_id', $externalId)
                    ->first();

                $likes = is_numeric($item['like_count'] ?? null)
                    ? (int) $item['like_count']
                    : (int) ($existing?->likes ?? 0);
                $comments = is_numeric($item['comments_count'] ?? null)
                    ? (int) $item['comments_count']
                    : (int) ($existing?->comments ?? 0);
                $views = (int) ($existing?->views ?? 0);
                $reach = (int) ($existing?->reach ?? 0);
                $shares = (int) ($existing?->shares ?? 0);
                $saved = (int) ($existing?->saved ?? 0);

                $cooldownKey = "instagram-account-media-insights:{$account->id}:{$externalId}";

                if (Cache::has($cooldownKey)) {
                    $cooldown++;
                } else {
                    try {
                        $insightResponse = $this->composio->getIgMediaInsights(
                            $externalId,
                            self::MEDIA_METRICS,
                            $connectedAccountId,
                            $composioUserId,
                        );
                        $parsed = $this->parseMediaInsights((array) ($insightResponse['data'] ?? []));

                        if (array_key_exists('views', $parsed)) {
                            $views = $parsed['views'];
                        }

                        if (array_key_exists('reach', $parsed)) {
                            $reach = $parsed['reach'];
                        }

                        if (array_key_exists('likes', $parsed)) {
                            $likes = max($likes, $parsed['likes']);
                        }

                        if (array_key_exists('comments', $parsed)) {
                            $comments = max($comments, $parsed['comments']);
                        }

                        if (array_key_exists('shares', $parsed)) {
                            $shares = $parsed['shares'];
                        }

                        if (array_key_exists('saved', $parsed)) {
                            $saved = $parsed['saved'];
                        }

                        Cache::put($cooldownKey, true, now()->addMinutes(self::MEDIA_INSIGHTS_COOLDOWN_MINUTES));
                    } catch (Throwable) {
                        // Legacy or restricted media items still keep their public like/comment counts.
                    }
                }

                $publishedAt = null;
                if (is_string($item['timestamp'] ?? null) && $item['timestamp'] !== '') {
                    try {
                        $publishedAt = Carbon::parse($item['timestamp'])->utc();
                    } catch (Throwable) {
                        $publishedAt = null;
                    }
                }

                $row = $existing ?? new InstagramAccountMedia;
                $row->forceFill([
                    'user_id' => $user->id,
                    'instagram_account_id' => $account->id,
                    'content_id' => $knownContentIds[$externalId] ?? $existing?->content_id,
                    'external_media_id' => $externalId,
                    'media_type' => (string) ($item['media_type'] ?? 'IMAGE'),
                    'media_product_type' => is_string($item['media_product_type'] ?? null)
                        ? $item['media_product_type']
                        : null,
                    'caption' => is_string($item['caption'] ?? null) ? $item['caption'] : null,
                    'media_url' => is_string($item['media_url'] ?? null) ? $item['media_url'] : null,
                    'thumbnail_url' => is_string($item['thumbnail_url'] ?? null) ? $item['thumbnail_url'] : null,
                    'permalink' => is_string($item['permalink'] ?? null) ? $item['permalink'] : null,
                    'published_at' => $publishedAt,
                    'views' => $views,
                    'reach' => $reach,
                    'likes' => $likes,
                    'comments' => $comments,
                    'shares' => $shares,
                    'saved' => $saved,
                    'synced_at' => now(),
                ])->save();

                $mediaSynced++;
            }

            $syncedAny = true;
        } catch (Throwable $exception) {
            $warnings[] = "@{$account->username} media feed: {$exception->getMessage()}";
        }

        if ($syncedAny) {
            $accountUpdates['insights_summary'] = $summary;
            $accountUpdates['insights_synced_at'] = now();
            $account->forceFill($accountUpdates)->save();

            if ($previousLocalAvatar !== null) {
                Storage::disk('public')->delete($previousLocalAvatar);
            }
        }

        return [
            'synced' => $syncedAny,
            'media_synced' => $mediaSynced,
            'cooldown' => $cooldown,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeDailyInsights(User $user, InstagramAccount $account, array $data): ?int
    {
        /** @var array<string, array{reach?: int, follower_count?: int}> $byDay */
        $byDay = [];
        $reachTotal = null;

        foreach ((array) ($data['data'] ?? []) as $metric) {
            if (! is_array($metric)) {
                continue;
            }

            $name = (string) ($metric['name'] ?? '');

            if (! in_array($name, self::TIME_SERIES_METRICS, true)) {
                continue;
            }

            foreach ((array) ($metric['values'] ?? []) as $entry) {
                if (! is_array($entry) || ! is_numeric($entry['value'] ?? null)) {
                    continue;
                }

                $endTime = (string) ($entry['end_time'] ?? '');

                if ($endTime === '') {
                    continue;
                }

                try {
                    $day = Carbon::parse($endTime)->timezone(AppTimezone::name())->toDateString();
                } catch (Throwable) {
                    continue;
                }

                $value = (int) $entry['value'];
                $byDay[$day][$name] = $value;

                if ($name === 'reach') {
                    $reachTotal = ($reachTotal ?? 0) + $value;
                }
            }
        }

        foreach ($byDay as $day => $values) {
            $row = InstagramAccountDailyInsight::query()
                ->where('instagram_account_id', $account->id)
                ->where('date', $day)
                ->first() ?? new InstagramAccountDailyInsight;

            $row->forceFill([
                'user_id' => $user->id,
                'instagram_account_id' => $account->id,
                'date' => $day,
                'reach' => $values['reach'] ?? (int) ($row->reach ?? 0),
                'follower_count' => $values['follower_count'] ?? (int) ($row->follower_count ?? 0),
            ])->save();
        }

        return $reachTotal;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function parseMediaInsights(array $data): array
    {
        $totals = [];

        foreach ((array) ($data['data'] ?? []) as $metric) {
            if (! is_array($metric)) {
                continue;
            }

            $name = (string) ($metric['name'] ?? '');

            if (! in_array($name, self::MEDIA_METRICS, true)) {
                continue;
            }

            $value = $metric['values'][0]['value'] ?? ($metric['total_value']['value'] ?? null);

            if (is_numeric($value)) {
                $totals[$name] = (int) $value;
            }
        }

        return $totals;
    }

    /**
     * Map provider media IDs published via simedia back to their local `content_id`.
     *
     * @return array<string, int>
     */
    private function knownContentIdsForAccount(InstagramAccount $account): array
    {
        $rows = PublicationAttempt::query()
            ->join('schedules', 'schedules.id', '=', 'publication_attempts.schedule_id')
            ->where('schedules.instagram_account_id', $account->id)
            ->whereNotNull('publication_attempts.external_post_id')
            ->select(['publication_attempts.external_post_id', 'schedules.content_id'])
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $postId = trim((string) $row->external_post_id);

            if ($postId !== '') {
                $map[$postId] = (int) $row->content_id;
            }
        }

        return $map;
    }
}
