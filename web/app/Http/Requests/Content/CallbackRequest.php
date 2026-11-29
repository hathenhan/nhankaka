<?php

namespace App\Http\Requests\Content;

use App\Support\Vn;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * POST /yeu-cau-goi-lai. `website` is the honeypot: a bot that fills it gets a quiet success.
 */
class CallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => Vn::normalizePhone((string) $this->input('phone'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Vn::isValidPhone((string) $value)) {
                    $fail('Số điện thoại chưa hợp lệ, ví dụ 0981 580 000.');
                }
            }],
            'name' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:2000'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'source' => ['nullable', 'string', 'max:50'],
            'page_url' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => (string) $validator->errors()->first(),
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
