<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['slug', 'name', 'description', 'content_type', 'config'])]
class Template extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'config' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<static>  $query
     * @param  mixed  $value
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return $query->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', (int) auth()->id());
    }
}
