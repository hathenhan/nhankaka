<?php

namespace Tests\Feature\Kernel;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    public function test_the_application_runs_in_vietnamese(): void
    {
        $this->assertSame('vi', config('app.locale'));
        $this->assertSame('vi', config('app.fallback_locale'));
        $this->assertSame('vi', app()->getLocale());
        $this->assertSame('Asia/Ho_Chi_Minh', config('app.timezone'));
    }

    public function test_every_framework_message_is_translated(): void
    {
        $frameworkLang = base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en');

        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $english = Arr::dot(Arr::except(require $frameworkLang."/{$file}.php", ['custom', 'attributes']));
            $vietnamese = Arr::dot(require lang_path("vi/{$file}.php"));

            foreach ($english as $key => $line) {
                $this->assertArrayHasKey($key, $vietnamese, "{$file}.{$key} is not translated");
                $this->assertNotSame($line, $vietnamese[$key], "{$file}.{$key} is still English");

                // The same placeholders as the original (the attribute may be implied, e.g. "Mật khẩu hiện tại").
                preg_match_all('/:[a-z_]+/', $line, $expected);
                foreach (array_diff($expected[0], [':attribute']) as $placeholder) {
                    $this->assertStringContainsString($placeholder, $vietnamese[$key], "{$file}.{$key} lost {$placeholder}");
                }
            }
        }
    }

    public function test_validation_messages_read_naturally_with_attribute_names(): void
    {
        $validator = Validator::make(
            [
                'name' => '',
                'phone' => 'abc',
                'email' => 'not-an-email',
                'province_code' => '',
                'quantity' => 0,
                'password' => 'short',
                'rental_start_date' => '2020-01-01',
                'note' => str_repeat('a', 600),
            ],
            [
                'name' => 'required',
                'phone' => 'regex:/^0\d{9}$/',
                'email' => 'email',
                'province_code' => 'required',
                'quantity' => 'integer|min:1',
                'password' => 'min:8|confirmed',
                'rental_start_date' => 'date|after_or_equal:2026-01-01',
                'note' => 'max:500',
                'company_tax_code' => 'required_with:name,phone',
            ],
        );

        $errors = $validator->errors();

        $this->assertSame('Vui lòng nhập Họ và tên.', $errors->first('name'));
        $this->assertStringStartsWith('Số điện thoại không hợp lệ.', $errors->first('phone'));
        $this->assertSame('Email phải là một địa chỉ email hợp lệ.', $errors->first('email'));
        $this->assertSame('Vui lòng chọn Tỉnh/Thành phố.', $errors->first('province_code'));
        $this->assertSame('Số lượng phải từ 1 trở lên.', $errors->first('quantity'));
        $this->assertSame('Mật khẩu phải có ít nhất 8 ký tự.', $errors->first('password'));
        $this->assertSame('Ngày bắt đầu thuê phải là ngày từ 2026-01-01 trở đi.', $errors->first('rental_start_date'));
        $this->assertSame('Ghi chú không được dài quá 500 ký tự.', $errors->first('note'));
        $this->assertSame('Vui lòng nhập Mã số thuế khi đã nhập Họ và tên / Số điện thoại.', $errors->first('company_tax_code'));
    }

    public function test_auth_password_and_pagination_lines(): void
    {
        $this->assertSame('Thông tin đăng nhập không đúng.', __('auth.failed'));
        $this->assertSame('Bạn đã thử đăng nhập quá nhiều lần. Vui lòng thử lại sau 30 giây.', __('auth.throttle', ['seconds' => 30]));
        $this->assertSame('Mật khẩu của bạn đã được đặt lại.', __('passwords.reset'));
        $this->assertSame('&laquo; Trang trước', __('pagination.previous'));
        $this->assertSame('Trang sau &raquo;', __('pagination.next'));
    }
}
