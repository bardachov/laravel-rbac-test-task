<?php

namespace App\Models;

use App\Enums\AccessAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of the audit trail: a single role or permission that was granted
 * to, or revoked from, a user or a role.
 *
 * @property AccessAction $action
 * @property-read User|Role|null $subject null once the record has been deleted
 * @property-read Role|Permission|null $target null once the record has been deleted
 */
#[Fillable(['action', 'subject_type', 'subject_id', 'target_type', 'target_id', 'actor_id'])]
class AccessLog extends Model
{
    /**
     * Log rows are written once and never edited, so only created_at is kept.
     */
    public const UPDATED_AT = null;

    /**
     * Who gained or lost access: a User or a Role.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * What was granted or revoked: a Role or a Permission.
     *
     * @return MorphTo<Model, $this>
     */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The user who made the change. Null when there is no authenticated user
     * (seeders, console commands, or this API, which has no authentication).
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AccessAction::class,
        ];
    }
}
