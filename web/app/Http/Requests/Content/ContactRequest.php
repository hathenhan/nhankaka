<?php

namespace App\Http\Requests\Content;

use App\Support\Vn;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /lien-he (name, phone, optional email, message, honeypot `website`).
 */
class ContactRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Vn::isValidPhone((string) $value)) {
                    $fail('Số điện thoại chưa hợp lệ, ví dụ 0981 580 000.');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
