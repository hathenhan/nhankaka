<?php

namespace App\Http\Requests\Account;

use App\Models\Customer;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends AccountRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => [
                'required', 'string', 'max:200',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var Customer $customer */
                    $customer = Auth::guard('customer')->user();

                    if (! Hash::check((string) $value, (string) $customer->password)) {
                        $fail('Mật khẩu hiện tại chưa đúng.');
                    }
                },
            ],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults(), 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu cần tối thiểu 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại chưa khớp.',
            'password.different' => 'Mật khẩu mới cần khác mật khẩu hiện tại.',
        ];
    }
}
