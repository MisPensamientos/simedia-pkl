<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['content_batch_id', 'instagram_account_id', 'content_id', 'reference_label', 'reference_source', 'reference_url', 'reference_image', 'reference_summary', 'reference_id', 'status', 'error'])]
class ContentBatchItem extends Model
{
    /** @return BelongsTo<ContentBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ContentBatch::class, 'content_batch_id');
    }

    /** @return BelongsTo<InstagramAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class, 'instagram_account_id');
    }

    /** @return BelongsTo<Content, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
