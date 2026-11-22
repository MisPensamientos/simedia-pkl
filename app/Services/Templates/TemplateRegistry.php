<?php

namespace App\Services\Templates;

use App\Models\Template;

class TemplateRegistry
{
    /**
     * @return list<string>
     */
    public function allIdsForUser(int $userId): array
    {
        $builtIn = array_values((array) config('templates.ids', []));
        $custom = Template::query()
            ->where('user_id', $userId)
            ->pluck('slug')
            ->all();

        return array_values(array_unique([...$builtIn, ...$custom]));
    }

    public function existsForUser(int $userId, string $templateId): bool
    {
        return in_array($templateId, $this->allIdsForUser($userId), true);
    }
}
