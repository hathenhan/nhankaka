<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /so-sanh/them and /so-sanh/xoa: `product_id` (positive integer). Whether
 * the product exists and is active is checked by the controller.
 */
class CompareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Vui lòng chọn sản phẩm để so sánh.',
            'product_id.integer' => 'Sản phẩm không hợp lệ.',
            'product_id.min' => 'Sản phẩm không hợp lệ.',
            'product_id.max' => 'Sản phẩm không hợp lệ.',
        ];
    }

    public function productId(): int
    {
        return (int) $this->validated('product_id');
    }
}
