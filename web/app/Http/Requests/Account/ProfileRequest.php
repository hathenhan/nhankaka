<?php

namespace App\Http\Requests\Account;

use App\Models\Customer;
use App\Support\Vn;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Profile update. Phone and e-mail are what a customer logs in and recovers the
 * account with, so changing either needs the current password.
 */
class ProfileRequest extends AccountRequest
{
    private function customer(): Customer
    {
        /** @var Customer */
        return Auth::guard('customer')->user();
    }

    protected function prepareForValidation(): void
    {
        $this->tidy(['name', 'company_name']);
        $this->tidy(['email', 'tax_code'], lowercase: true);
        $this->tidyPhone();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->customer();

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => [
                'required', 'string', 'max:20',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Vn::isValidPhone((string) $value)) {
                        $fail('Số điện thoại không hợp lệ. Ví dụ: 0981 580 000.');
                    }
                },
                Rule::unique('customers', 'phone')->ignore($customer->getKey()),
            ],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150', Rule::unique('customers', 'email')->ignore($customer->getKey())],
            'company_name' => ['nullable', 'string', 'max:150'],
            'tax_code' => ['nullable', 'string', 'regex:/^\d{10}(-?\d{3})?$/'],
            'current_password' => [
                Rule::requiredIf(fn (): bool => $this->changesLogin()),
                'nullable', 'string', 'max:200',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->changesLogin() && ! Hash::check((string) $value, (string) $this->customer()->password)) {
                        $fail('Mật khẩu hiện tại chưa đúng.');
                    }
                },
            ],
        ];
    }

    /**
     * Whether the phone number or e-mail differs from the stored one.
     */
    public function changesLogin(): bool
    {
        $customer = $this->customer();
        $email = $this->input('email');

        return (string) $this->input('phone') !== (string) $customer->phone
            || (is_string($email) ? mb_strtolower($email, 'UTF-8') : '') !== (string) $customer->email;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập họ tên.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.unique' => 'Số điện thoại này đã được dùng cho một tài khoản khác.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'email.unique' => 'Email này đã được dùng cho một tài khoản khác.',
            'tax_code.regex' => 'Mã số thuế gồm 10 hoặc 13 chữ số.',
            'current_password.required' => 'Nhập mật khẩu hiện tại để đổi số điện thoại hoặc email.',
        ];
    }
}
