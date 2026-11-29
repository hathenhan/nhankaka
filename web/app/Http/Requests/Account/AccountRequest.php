<?php

namespace App\Http\Requests\Account;

use App\Support\Vn;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of the account forms: Vietnamese attribute names, a honeypot field and a few
 * input helpers.
 */
abstract class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'họ tên',
            'phone' => 'số điện thoại',
            'email' => 'email',
            'password' => 'mật khẩu',
            'current_password' => 'mật khẩu hiện tại',
            'login' => 'số điện thoại hoặc email',
            'company_name' => 'tên công ty',
            'tax_code' => 'mã số thuế',
            'recipient_name' => 'tên người nhận',
            'province_code' => 'tỉnh / thành phố',
            'ward' => 'phường / xã',
            'address_line' => 'địa chỉ',
        ];
    }

    /**
     * A bot filled the hidden field.
     */
    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }

    /**
     * Collapse spaces; an empty value becomes null. Applied to the given keys before validation.
     *
     * @param  list<string>  $keys
     */
    protected function tidy(array $keys, bool $lowercase = false): void
    {
        $merge = [];

        foreach ($keys as $key) {
            $value = $this->input($key);

            if (! is_string($value)) {
                continue;
            }

            $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
            $merge[$key] = $value === '' ? null : ($lowercase ? mb_strtolower($value, 'UTF-8') : $value);
        }

        $this->merge($merge);
    }

    protected function tidyPhone(string $key = 'phone'): void
    {
        $value = $this->input($key);

        if (is_string($value)) {
            $this->merge([$key => Vn::normalizePhone($value)]);
        }
    }
}
