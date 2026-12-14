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
        if (! is_array($value) || ! array_is_list($value) || $this->isObjectInPayload($attribute)) {
            $fail('validation.list')->translate();
        }
    }

    private function isObjectInPayload(string $attribute): bool
    {
        if (! $this->request->isJson()) {
            return false;
        }

        $payload = json_decode($this->request->getContent());

        return $payload instanceof stdClass && ($payload->{$attribute} ?? null) instanceof stdClass;
    }
}
