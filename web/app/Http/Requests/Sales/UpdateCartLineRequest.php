<?php

namespace App\Http\Requests\Sales;

/**
 * PATCH /gio-hang/{line}: a new quantity and, for a rental line, a new duration.
 */
class UpdateCartLineRequest extends SalesRequest
{
    protected $redirectRoute = 'cart.show';

    protected function prepareForValidation(): void
    {
        $this->merge([
            'rental_duration' => $this->input('rental_duration') === '' ? null : $this->input('rental_duration'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'rental_duration' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.*' => 'Số lượng phải là số nguyên từ 1 đến 20.',
            'rental_duration.*' => 'Thời gian thuê không hợp lệ.',
        ];
    }
}
