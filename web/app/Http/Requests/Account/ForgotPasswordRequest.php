<?php

namespace App\Http\Requests\Account;

class ForgotPasswordRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->tidy(['email'], lowercase: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'website' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Vui lòng nhập email đã đăng ký tài khoản.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
        ];
    }
}
