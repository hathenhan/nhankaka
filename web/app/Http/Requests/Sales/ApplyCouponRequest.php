<?php

namespace App\Http\Requests\Sales;

/**
 * POST /gio-hang/ma-giam-gia.
 */
class ApplyCouponRequest extends SalesRequest
{
    protected $redirectRoute = 'cart.show';

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => $this->trimmed('code')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã giảm giá.',
            'code.*' => 'Mã giảm giá không hợp lệ.',
        ];
    }
}
