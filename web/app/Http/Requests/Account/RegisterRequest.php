<?php

namespace App\Http\Requests\Account;

use App\Models\Customer;
use App\Support\Vn;
use Closure;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->tidy(['name']);
        $this->tidy(['email'], lowercase: true);
        $this->tidyPhone();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => [
                'required', 'string', 'max:20',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Vn::isValidPhone((string) $value)) {
                        $fail('Số điện thoại không hợp lệ. Ví dụ: 0981 580 000.');
                    } elseif (Customer::query()->where('phone', Vn::normalizePhone((string) $value))->exists()) {
                        $fail('Số điện thoại này đã được đăng ký. Hãy đăng nhập hoặc dùng chức năng quên mật khẩu.');
                    }
                },
            ],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150', 'unique:customers,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'max:200'],
            'website' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập họ tên.',
            'name.min' => 'Họ tên quá ngắn.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'email.unique' => 'Email này đã được đăng ký. Hãy đăng nhập hoặc dùng chức năng quên mật khẩu.',
            'password.required' => 'Vui lòng đặt mật khẩu.',
            'password.min' => 'Mật khẩu cần tối thiểu 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại chưa khớp.',
        ];
    }
}
