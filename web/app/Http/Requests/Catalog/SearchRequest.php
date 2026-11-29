<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /search and /search/goi-y: `q` is coerced to a trimmed string of at most
 * 80 characters (anything else becomes ""), so a strange query string never
 * turns a search page into a validation redirect.
 */
class SearchRequest extends FormRequest
{
    public const MAX_LENGTH = 80;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $q = $this->query('q');
        $q = is_string($q) ? preg_replace('/\s+/u', ' ', trim($q)) : '';

        $this->merge(['q' => mb_substr((string) $q, 0, self::MAX_LENGTH)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
        ];
    }

    public function term(): string
    {
        return trim((string) $this->input('q', ''));
    }
}
