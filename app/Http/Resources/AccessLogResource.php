<?php

namespace App\Http\Resources;

use App\Models\AccessLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AccessLog
 */
class AccessLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            // "name" is null when the record was deleted after the change was logged.
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'name' => $this->subject?->name,
            ],
            'target' => [
                'type' => $this->target_type,
                'id' => $this->target_id,
                'name' => $this->target?->name,
            ],
            'actor' => $this->actor ? ['id' => $this->actor->id, 'name' => $this->actor->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
