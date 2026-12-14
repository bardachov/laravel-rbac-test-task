<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Rules\JsonList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A list of role ids, for assigning roles (POST) or replacing them (PUT).
 */
class RoleIdsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // PUT replaces the whole set, so an empty list is meaningful there
            // ("remove every role"). For POST an empty list is a client mistake.
            'role_ids' => [$this->isMethod('PUT') ? 'present' : 'required', new JsonList($this)],
            'role_ids.*' => ['integer:strict', 'distinct', Rule::exists(Role::class, 'id')],
        ];
    }

    /**
     * The validated ids.
     *
     * "integer:strict" accepts JSON integers only. The plain "integer" rule also
     * lets "1", "+1", true and 1.0 through, and Eloquent's sync() compares ids
     * as strings: "+1" used to detach role 1 and never attach it again.
     *
     * @return list<int>
     */
    public function roleIds(): array
    {
        /** @var list<int> $ids */
        $ids = $this->validated('role_ids');

        return $ids;
    }
}
