<?php

namespace App\Services\Cache;

use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\Template;
use App\Support\AppTimezone;
use Illuminate\Support\Facades\Cache;

class SimediaCache
{
    public function analyticsKey(int $userId, string $lastDay): string
    {
        return "simedia:analytics:{$userId}:{$lastDay}";
    }

    public function templatesKey(int $userId): string
    {
        return "simedia:templates:{$userId}";
    }

    public function syncVersionKey(int $userId): string
    {
        return "simedia:sync-ver:{$userId}";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function templates(int $userId): array
    {
        return Cache::remember($this->templatesKey($userId), now()->addMinutes(15), fn (): array => TemplateResource::collection(
            Template::query()->where('user_id', $userId)->orderBy('name')->get()
        )->resolve());
    }

    public function forgetAnalytics(int $userId): void
    {
        Cache::forget($this->analyticsKey($userId, AppTimezone::todayString()));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function templatesRecent(int $userId): array
    {
        return Cache::remember($this->templatesKey($userId).':recent', now()->addMinutes(15), fn (): array => TemplateResource::collection(
            Template::query()->where('user_id', $userId)->orderByDesc('created_at')->get()
        )->resolve());
    }

    public function forgetTemplates(int $userId): void
    {
        Cache::forget($this->templatesKey($userId));
        Cache::forget($this->templatesKey($userId).':recent');
    }

    public function bumpSyncVersion(int $userId): int
    {
        $key = $this->syncVersionKey($userId);

        Cache::add($key, 0, 86400);

        return (int) Cache::increment($key);
    }

    public function syncVersion(int $userId): int
    {
        return (int) Cache::get($this->syncVersionKey($userId), 0);
    }
}
