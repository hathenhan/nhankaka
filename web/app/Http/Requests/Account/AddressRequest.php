<?php

namespace App\Http\Requests\Account;

use App\Support\Provinces;
use App\Support\Vn;
use Illuminate\Validation\Rule;

class AddressRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->tidy(['recipient_name', 'ward', 'address_line']);
        $this->tidyPhone();
        $this->merge(['is_default' => $this->boolean('is_default')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Vn::isValidPhone((string) $value)) {
                    $fail('Số điện thoại không hợp lệ. Ví dụ: 0981 580 000.');
                }
            }],
            'province_code' => ['required', 'string', Rule::in(Provinces::codes())],
            'ward' => ['nullable', 'string', 'max:100'],
            'address_line' => ['required', 'string', 'min:5', 'max:255'],
            'is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'recipient_name.required' => 'Vui lòng nhập tên người nhận.',
            'phone.required' => 'Vui lòng nhập số điện thoại người nhận.',
            'province_code.required' => 'Vui lòng chọn tỉnh / thành phố.',
            'province_code.in' => 'Tỉnh / thành phố không hợp lệ.',
            'address_line.required' => 'Vui lòng nhập địa chỉ nhận hàng.',
            'address_line.min' => 'Địa chỉ quá ngắn, vui lòng ghi rõ số nhà, tên đường.',
        ];
    }
}
