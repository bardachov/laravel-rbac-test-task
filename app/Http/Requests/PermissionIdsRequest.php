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
            'permission_ids.*' => ['integer:strict', 'distinct', Rule::exists(Permission::class, 'id')],
        ];
    }

    /**
     * The validated ids.
     *
     * "integer:strict" accepts JSON integers only. The plain "integer" rule also
     * lets "1", "+1", true and 1.0 through, and Eloquent's sync() compares ids
     * as strings: "+1" used to detach permission 1 and never attach it again.
     *
     * @return list<int>
     */
    public function permissionIds(): array
    {
        /** @var list<int> $ids */
        $ids = $this->validated('permission_ids');

        return $ids;
    }
}
