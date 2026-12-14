<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use stdClass;

/**
 * The value must be a list such as [1, 2, 3], not an object such as {"a": 1}.
 *
 * Laravel's own "list" rule cannot tell an empty JSON object from an empty JSON
 * array: PHP decodes both {} and [] to []. Where an empty list means "remove
 * everything" that difference matters, so for JSON requests this rule also
 * looks at the raw payload.
 */
final class JsonList implements ValidationRule
{
    public function __construct(private readonly Request $request) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ! array_is_list($value) || ! $this->isListInPayload($attribute)) {
            $fail('validation.list')->translate();
        }
    }

    /**
     * For a JSON request: is the raw value a JSON array? Whatever this check
     * cannot confirm counts as "no".
     */
    private function isListInPayload(string $attribute): bool
    {
        if (! $this->request->isJson()) {
            return true;
        }

        // Object mode keeps the difference: {} becomes stdClass, [] an array.
        //
        // It is also stricter than the array mode Laravel reads the body with.
        // A key that starts with a NUL byte decodes fine there and fails here,
        // so "the payload is not an object" must never be read as "it is a
        // list": {"\u0000a": 1, "role_ids": {}} would pass as an empty list.
        $payload = json_decode($this->request->getContent());

        return $payload instanceof stdClass && is_array($payload->{$attribute} ?? null);
    }
}
