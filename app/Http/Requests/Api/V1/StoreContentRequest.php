<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ContentAspect;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Services\Templates\TemplateRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creating a content with its first text version.
 *
 * The rules are the frontend's `WizardSavePayload` read back: every key it sends is accepted, and
 * the keys the server owns (`status`, `user_id`, the ids, the timestamps) are rejected rather than
 * silently ignored, so a client cannot believe it set them.
 *
 * Media is validated as an absolute `https://` URL. Anything else would end up in an `img src`, and
 * `javascript:` or `file://` must never reach the browser as media.
 */
class StoreContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content_type' => ['required', 'string', Rule::enum(ContentType::class)],
            'aspect' => ['sometimes', 'string', Rule::enum(ContentAspect::class)],
            'headline' => ['required', 'string'],
            'caption' => ['required', 'string'],
            // `present` so an explicit empty list is valid; absent is a different statement.
            'hashtags' => ['present', 'array'],
            'hashtags.*' => ['string'],
            'media_url' => ['sometimes', 'nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'news_source' => ['sometimes', 'nullable', 'string', 'max:100'],
            'news_url' => ['sometimes', 'nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'text_style' => ['sometimes', 'nullable', 'array:cover_title,cover_opening,slide_title,slide_body,cta_text'],
            'text_style.cover_title' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'text_style.cover_opening' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'text_style.slide_title' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'text_style.slide_body' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'text_style.cta_text' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'image_style' => ['sometimes', 'nullable', 'string', Rule::enum(ImageStyle::class)],
            'supporting_text' => ['sometimes', 'nullable', 'string'],
            'cover_category' => ['sometimes', 'nullable', 'string', 'max:24'],
            'show_category' => ['sometimes', 'boolean'],
            'cover_handle' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'photo_credit' => ['sometimes', 'nullable', 'string', 'max:160'],
            'show_source' => ['sometimes', 'boolean'],
            'slide_show_source' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_show_source.*' => ['nullable', 'boolean'],
            'slide_sources' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_sources.*' => ['nullable', 'string', 'max:100'],
            'credit_in_caption' => ['sometimes', 'boolean'],
            'slide_headlines' => ['sometimes', 'nullable', 'array'],
            // An empty slot is the placeholder a seed carries, and `ConvertEmptyStringsToNull` has
            // already turned it into null by the time these rules run. Both spellings mean "no text
            // yet", so both are accepted; the controller writes an empty string back.
            'slide_headlines.*' => ['nullable', 'string'],
            'slide_bodies' => ['sometimes', 'nullable', 'array'],
            'slide_bodies.*' => ['present', 'nullable', 'string'],
            'slide_media_urls' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_media_urls.*' => ['nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'slide_framings' => ['sometimes', 'nullable', 'array'],
            'slide_framings.*' => ['array:fit,x,y,zoom'],
            'slide_framings.*.fit' => ['required', 'string', Rule::in(['contain', 'cover'])],
            'slide_framings.*.x' => ['required', 'numeric', 'between:0,100'],
            'slide_framings.*.y' => ['required', 'numeric', 'between:0,100'],
            'slide_framings.*.zoom' => ['required', 'numeric', 'between:1,4'],
            'slide_media_types' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_media_types.*' => ['string', Rule::in(['image', 'video'])],
            'slide_clips' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_clips.*' => ['nullable', 'array:start,end'],
            'slide_clips.*.start' => ['nullable', 'numeric', 'min:0'],
            'slide_clips.*.end' => ['nullable', 'numeric', function (string $attribute, mixed $value, \Closure $fail): void {
                $index = explode('.', $attribute)[1] ?? null;
                $start = request()->input("slide_clips.{$index}.start");

                if (is_numeric($start) && is_numeric($value) && $value <= $start) {
                    $fail('The clip end must be greater than its start.');
                }
            }],
            'slide_audio' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_audio.*' => ['nullable', 'boolean'],
            'slide_covers' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_covers.*' => ['nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'slide_cover_selected' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_cover_selected.*' => ['nullable', 'boolean'],
            'slide_template_overlays' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_template_overlays.*' => ['nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'slide_template_enabled' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_template_enabled.*' => ['nullable', 'boolean'],
            'slide_hidden_slots' => ['sometimes', 'nullable', 'array', 'max:10'],
            'slide_hidden_slots.*' => ['nullable', 'array', 'max:5'],
            'slide_hidden_slots.*.*' => ['string', Rule::in(['category', 'headline', 'opening', 'handle', 'source'])],
            'targets' => ['sometimes', 'array', 'max:10'],
            'targets.*.account_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('instagram_accounts', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()?->id ?? 0)
                ),
            ],
            'targets.*.template_id' => [
                'nullable', 'string', 'max:255',
                Rule::in(app(TemplateRegistry::class)->allIdsForUser((int) $this->user()?->id)),
            ],
            'targets.*.media_urls' => ['sometimes', 'nullable', 'array', 'max:10'],
            'targets.*.media_urls.*' => ['string', 'starts_with:https://', 'url', 'max:2048'],
            // The slides as the template drew them. Same rule as every other media URL: Instagram
            // fetches it over the public internet, so a blob: or relative path is refused here.
            'targets.*.rendered_media_urls' => ['sometimes', 'nullable', 'array', 'max:10'],
            'targets.*.rendered_media_urls.*' => ['string', 'starts_with:https://', 'url', 'max:2048'],
            'targets.*.rendered_fingerprint' => ['sometimes', 'nullable', 'string', 'max:64'],
            'targets.*.rendered_video_urls' => ['sometimes', 'nullable', 'array', 'max:10'],
            'targets.*.rendered_video_urls.*' => ['nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
            'targets.*.rendered_video_fingerprints' => ['sometimes', 'nullable', 'array', 'max:10'],
            'targets.*.rendered_video_fingerprints.*' => ['nullable', 'string', 'max:64'],
            'draft_ready' => ['sometimes', 'boolean'],
            // Server-owned keys are rejected, not ignored: a client that sends one should learn it
            // did not take effect rather than believe it set it.
            'sync_batch_siblings' => ['sometimes', 'boolean'],
            'status' => ['prohibited'],
            'user_id' => ['prohibited'],
            'owner_id' => ['prohibited'],
            'selected_version_id' => ['prohibited'],
            'draft_ready_at' => ['prohibited'],
            'id' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
        ];
    }

    /**
     * Body and media lists are positional: one entry per slide.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('content_type');
            $aspect = $this->input('aspect');

            if ($type !== ContentType::Reels->value && $aspect === ContentAspect::Reels->value) {
                $validator->errors()->add('aspect', 'Only a Reel uses the 9/16 aspect.');
            }

            if ($this->input('content_type') !== ContentType::Carousel->value) {
                return;
            }

            $bodies = $this->input('slide_bodies');

            if (is_array($bodies) && (count($bodies) < 2 || count($bodies) > 5)) {
                $validator->errors()->add('slide_bodies', 'A carousel needs two to five slide bodies.');

                return;
            }

            $media = $this->input('slide_media_urls');

            if (is_array($bodies) && is_array($media) && count($media) !== count($bodies)) {
                $validator->errors()->add('slide_bodies', 'Slide bodies and slide media must line up.');
            }
        });
    }
}
