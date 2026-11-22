<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\JobLogStatus;
use App\Models\JobLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobLog */
class JobLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $failedAfterHttp = $this->status === JobLogStatus::Passed
            && $this->http_status !== null
            && $this->http_status >= 400;

        return [
            'id' => (int) $this->id,
            'job_class' => $this->job_class,
            'job_label' => $this->job_label,
            'subject_label' => $this->subject_label,
            'queue' => $this->queue,
            'status' => $failedAfterHttp ? JobLogStatus::Failed->value : $this->status->value,
            'http_status' => $this->http_status,
            'attempts' => (int) $this->attempts,
            'duration_ms' => $this->duration_ms,
            'error_message' => $failedAfterHttp && $this->error_message === null
                ? 'The job finished after the provider returned HTTP '.$this->http_status.'.'
                : $this->error_message,
            'context' => $this->context,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
