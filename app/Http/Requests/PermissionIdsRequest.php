<?php

namespace App\Http\Requests;

use App\Models\Permission;
use App\Rules\JsonList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A list of permission ids, for granting permissions (POST) or replacing them (PUT).
 */
class PermissionIdsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // PUT replaces the whole set, so an empty list is meaningful there
            // ("remove every permission"). For POST an empty list is a client mistake.
            'permission_ids' => [$this->isMethod('PUT') ? 'present' : 'required', new JsonList($this)],
            'permission_ids.*' => ['integer', 'distinct', Rule::exists(Permission::class, 'id')],
        ];
    }
}
