<?php

namespace App\Services\Templates;

use App\Models\Template;
use App\Services\Cache\SimediaCache;
use App\Models\User;

class DefaultTemplateSeeder
{
    public function __construct(private DefaultTemplateCatalog $catalog, private SimediaCache $cache) {}

    public function ensureSeededFor(User $user): void
    {
        if ($user->default_templates_seeded_at !== null) {
            return;
        }

        $this->restoreMissingFor($user);
        $user->forceFill(['default_templates_seeded_at' => now()])->save();
    }

    public function restoreMissingFor(User $user): int
    {
        $entries = $this->catalog->all();
        $existing = Template::query()
            ->where('user_id', $user->id)
            ->whereIn('slug', array_column($entries, 'slug'))
            ->pluck('slug')
            ->all();
        $existing = array_flip($existing);
        $restored = 0;

        foreach ($entries as $entry) {
            if (isset($existing[$entry['slug']])) {
                continue;
            }

            $template = new Template;
            $template->forceFill([
                'user_id' => $user->id,
                'slug' => $entry['slug'],
                'name' => $entry['name'],
                'description' => $entry['description'],
                'content_type' => $entry['content_type'],
                'config' => $entry['config'],
            ])->save();
            $restored++;
        }

        if ($restored > 0) {
            $this->cache->forgetTemplates($user->id);
        }

        return $restored;
    }
}
