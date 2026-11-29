<?php

namespace App\Http\Requests\B2b;

use App\Enums\QuoteNeed;
use App\Services\B2b\QuoteService;
use App\Support\Provinces;
use App\Support\Vn;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /bao-gia: B2B quote request. `website` is the honeypot and must stay empty.
 */
class StoreQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => Vn::normalizePhone((string) $this->input('phone')) ?? '',
            'tax_code' => preg_replace('/[\s.\-]+/', '', (string) $this->input('tax_code')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'need' => ['required', Rule::enum(QuoteNeed::class)],
            'product_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && ! app(QuoteService::class)->isQuotableProduct((int) $value)) {
                    $fail('Sản phẩm bạn chọn hiện không có sẵn để báo giá.');
                }
            }],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'rental_duration' => ['nullable', 'string', 'max:100'],
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Vn::isValidPhone((string) $value)) {
                    $fail('Số điện thoại chưa hợp lệ, ví dụ 0981 580 000.');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'company_name' => ['nullable', 'string', 'max:190'],
            'tax_code' => ['nullable', 'regex:/^(\d{10}|\d{13})$/'],
            'province_code' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && ! Provinces::exists((string) $value)) {
                    $fail('Tỉnh/Thành phố không hợp lệ.');
                }
            }],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tax_code.regex' => 'Mã số thuế gồm 10 hoặc 13 chữ số.',
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
