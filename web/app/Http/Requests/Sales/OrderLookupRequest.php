<?php

namespace App\Http\Requests\Sales;

/**
 * POST /tra-cuu-don-hang: order code + phone number. `website` is the honeypot.
 */
class OrderLookupRequest extends SalesRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->input('code')) ? mb_strtoupper(trim($this->input('code'))) : $this->input('code'),
            'phone' => $this->trimmed('phone'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã đơn hàng.',
            'phone.required' => 'Vui lòng nhập số điện thoại đặt hàng.',
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
