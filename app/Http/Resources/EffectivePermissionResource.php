<?php

namespace App\Http\Resources;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A permission a user effectively holds, together with where it comes from.
 * Expects a model loaded by User::effectivePermissions().
 *
 * @mixin Permission
 *
 * @property-read bool $is_direct added by the query in User::effectivePermissions()
 *
 * @see User::effectivePermissions()
 */
class EffectivePermissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'direct' => $this->is_direct,
            'via_roles' => $this->roles->pluck('name'),
        ];
    }
}
