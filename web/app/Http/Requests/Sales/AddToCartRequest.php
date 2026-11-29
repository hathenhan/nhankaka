<?php

namespace App\Http\Requests\Sales;

/**
 * POST /gio-hang/them (docs/ARCHITECTURE.md §12). Only ids, a quantity and the
 * rental choice are accepted: a price, name or total in the request is ignored.
 */
class AddToCartRequest extends SalesRequest
{
    /**
     * A failed plain form post lands on the cart page: the product pages are
     * served from the page cache and cannot show a flashed error.
     */
    protected $redirectRoute = 'cart.show';

    protected function prepareForValidation(): void
    {
        $this->merge([
            'quantity' => $this->input('quantity') === null || $this->input('quantity') === '' ? 1 : $this->input('quantity'),
            'mode' => $this->input('mode') === null || $this->input('mode') === '' ? 'sale' : $this->input('mode'),
            'variant_id' => $this->input('variant_id') === '' ? null : $this->input('variant_id'),
            'rental_start_date' => $this->input('rental_start_date') === '' ? null : $this->input('rental_start_date'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'mode' => ['required', 'string', 'in:sale,rental'],
            'rental_plan_id' => ['nullable', 'required_if:mode,rental', 'integer', 'min:1'],
            'rental_duration' => ['nullable', 'required_if:mode,rental', 'integer', 'min:1', 'max:1000'],
            'rental_start_date' => ['nullable', 'date_format:Y-m-d'],
            'buy_now' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.*' => 'Sản phẩm không hợp lệ.',
            'variant_id.*' => 'Phiên bản sản phẩm không hợp lệ.',
            'quantity.*' => 'Số lượng phải là số nguyên từ 1 đến 20.',
            'mode.*' => 'Hình thức mua không hợp lệ.',
            'rental_plan_id.*' => 'Vui lòng chọn gói thuê.',
            'rental_duration.*' => 'Thời gian thuê không hợp lệ.',
            'rental_start_date.*' => 'Ngày bắt đầu thuê không hợp lệ.',
        ];
    }

    public function buyNow(): bool
    {
        return $this->boolean('buy_now');
    }
}
