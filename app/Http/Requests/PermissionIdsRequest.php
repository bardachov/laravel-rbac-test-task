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

    /**
     * The validated ids as integers.
     *
     * The "integer" rule also accepts strings such as "1" and "+1". Eloquent's
     * sync() compares ids as strings, so "+1" would detach permission 1 and never
     * attach it again. Nothing but real integers leaves this class.
     *
     * @return list<int>
     */
    public function permissionIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('permission_ids');

        return array_map(intval(...), $ids);
    }
}
