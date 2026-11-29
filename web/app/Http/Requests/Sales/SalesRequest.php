<?php

namespace App\Http\Requests\Sales;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base of the sales form requests: JSON callers get the envelope of
 * docs/ARCHITECTURE.md §12 (`{ok: false, message, errors}`, 422); plain form
 * posts are redirected back with the errors and their input as usual.
 */
abstract class SalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'ok' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()->toArray(),
            ], 422));
        }

        parent::failedValidation($validator);
    }

    /**
     * Trim a string input; an empty string becomes null.
     */
    protected function trimmed(string $key): ?string
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/[ \t]+/u', ' ', $value) ?? $value);

        return $value === '' ? null : $value;
    }
}
