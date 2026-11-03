<?php

namespace App\Models;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One post, owned by one user.
 *
 * Route binding is scoped to the owner, so a row belonging to someone else resolves to 404 before
 * any controller runs — the listener never learns whether the id exists.
 *
 * `user_id` and `selected_version_id` are deliberately not fillable: ownership is assigned from the
 * session and the selected version is validated against this content's own versions, never taken
 * from request input.
 */
#[Fillable([
    'title', 'content_type', 'aspect', 'status',
    'media_url', 'news_source', 'news_url', 'text_style', 'image_style', 'draft_ready_at',
])]
class Content extends Model
{
    /** @use HasFactory<ContentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'content_type' => ContentType::class,
            'aspect' => ContentAspect::class,
            'status' => ContentStatus::class,
            'text_style' => 'array',
            'image_style' => ImageStyle::class,
            'draft_ready_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ContentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class);
    }

    /** @return HasMany<ContentTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(ContentTarget::class);
    }

    /** @return HasMany<Schedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /** @return HasMany<ContentGeneration, $this> */
    public function generations(): HasMany
    {
        return $this->hasMany(ContentGeneration::class);
    }

    /** @return HasMany<ImageGenerationBatch, $this> */
    public function imageBatches(): HasMany
    {
        return $this->hasMany(ImageGenerationBatch::class);
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function selectedVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'selected_version_id');
    }

    /**
     * Scope route binding to the signed-in owner.
     *
     * @param  Builder<static>  $query
     * @param  mixed  $value
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return $query->where($field ?? $this->getRouteKeyName(), $value)
            ->where('user_id', (int) auth()->id());
    }
}
