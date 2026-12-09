<?php

namespace App\Services\Analytics;

use App\Enums\PublicationState;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Composio\ComposioClient;
use App\Services\Composio\ComposioUserIdResolver;
use App\Support\AppTimezone;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Refreshes the caller's published posts only when the Analytics button asks.
 *
 * Instagram media insights are lifetime totals; `post_metrics` is a daily series. The difference
 * against the rows already stored is written to today's row, so the chart's sum still equals the
 * provider total. No scheduler calls this service.
 */
class PublicationInsightRefresher
{
    private const COOLDOWN_MINUTES = 1;

    private const METRICS = ['views', 'likes', 'comments'];

    public function __construct(
        private readonly ComposioClient $composio,
        private readonly ComposioUserIdResolver $userIds,
    ) {}

    /**
     * @return array{refreshed: int, skipped: int, cooldown: int, warnings: list<string>}
     */
    public function refresh(User $user, ?int $accountId = null): array
    {
        $refreshed = 0;
        $skipped = 0;
        $cooldown = 0;
        $warnings = [];

        $schedules = Schedule::query()
            ->where('user_id', $user->id)
            ->where('state', PublicationState::Published->value)
            ->when($accountId !== null, fn ($query) => $query->where('instagram_account_id', $accountId))
            ->with(['content', 'instagramAccount', 'latestAttempt'])
            ->get();

        foreach ($schedules as $schedule) {
            $mediaId = (string) ($schedule->latestAttempt?->external_post_id ?? '');
            $account = $schedule->instagramAccount;

            if ($mediaId === ''
                || $account === null
                || ! $account->isConnected()
                || (string) $account->connected_account_id === '') {
                $skipped++;

                continue;
            }

            $cooldownKey = 'instagram-insights:'.$schedule->id;

            if (Cache::has($cooldownKey)) {
                $cooldown++;
                $skipped++;

                continue;
            }

            try {
                $result = $this->composio->getIgMediaInsights(
                    $mediaId,
                    self::METRICS,
                    (string) $account->connected_account_id,
                    $this->userIds->forUser($user),
                );

                $totals = $this->totals($result['data'] ?? []);

                if ($totals === []) {
                    $warnings[] = "Insights unavailable for content {$schedule->content_id}.";
                    $skipped++;

                    continue;
                }

                $this->store($user, $schedule, $totals);
                Cache::put($cooldownKey, true, now()->addMinutes(self::COOLDOWN_MINUTES));
                $refreshed++;
            } catch (Throwable $exception) {
                $warnings[] = "Content {$schedule->content_id}: {$exception->getMessage()}";
                $skipped++;
            }
        }

        return compact('refreshed', 'skipped', 'cooldown', 'warnings');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function totals(array $data): array
    {
        $totals = [];

        foreach ((array) ($data['data'] ?? []) as $metric) {
            if (! is_array($metric)) {
                continue;
            }

            $name = (string) ($metric['name'] ?? '');

            if (! in_array($name, self::METRICS, true)) {
                continue;
            }

            $value = $metric['values'][0]['value'] ?? null;

            if (is_numeric($value)) {
                $totals[$name] = (int) $value;
            }
        }

        return $totals;
    }

    /**
     * @param  array<string, int>  $totals
     */
    private function store(User $user, Schedule $schedule, array $totals): void
    {
        $today = AppTimezone::todayString();

        $row = PostMetric::query()
            ->where('content_id', $schedule->content_id)
            ->where('date', $today)
            ->first();

        $prior = PostMetric::query()
            ->where('content_id', $schedule->content_id)
            ->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(likes), 0) as likes, coalesce(sum(comments), 0) as comments')
            ->first();

        $values = [];

        foreach (self::METRICS as $field) {
            if (! array_key_exists($field, $totals)) {
                continue;
            }

            $delta = max(0, $totals[$field] - (int) ($prior?->{$field} ?? 0));
            $values[$field] = (int) ($row?->{$field} ?? 0) + $delta;
        }

        if ($values === []) {
            return;
        }

        $row ??= new PostMetric;
        $row->forceFill([
            'user_id' => $user->id,
            'content_id' => $schedule->content_id,
            'instagram_account_id' => $schedule->instagram_account_id,
            'date' => $today,
            ...$values,
        ])->save();
    }
}
