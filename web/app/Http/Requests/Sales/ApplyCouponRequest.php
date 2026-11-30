<?php

namespace App\Http\Requests\Sales;

/**
 * POST /gio-hang/ma-giam-gia (`code`; `return_to=checkout` when sent from the checkout page).
 */
class ApplyCouponRequest extends SalesRequest
{
    protected $redirectRoute = 'cart.show';

    /**
     * The coupon box of the checkout page (`return_to=checkout`) gets its errors back there.
     */
    protected function getRedirectUrl(): string
    {
        return $this->input('return_to') === 'checkout'
            ? $this->redirector->getUrlGenerator()->route('checkout.show')
            : parent::getRedirectUrl();
    }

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
