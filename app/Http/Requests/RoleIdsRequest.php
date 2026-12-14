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
            'role_ids.*' => ['integer', 'distinct', Rule::exists(Role::class, 'id')],
        ];
    }

    /**
     * The validated ids as integers.
     *
     * The "integer" rule also accepts strings such as "1" and "+1". Eloquent's
     * sync() compares ids as strings, so "+1" would detach role 1 and never
     * attach it again. Nothing but real integers leaves this class.
     *
     * @return list<int>
     */
    public function roleIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('role_ids');

        return array_map(intval(...), $ids);
    }
}
