<?php

namespace App\Filament\Pages\Settings;

use App\Services\Payment\PaymentConfig;
use App\Support\Settings;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

/**
 * Payment gateways and the bank account used for VietQR transfers. Administrators only:
 * the credentials here move money. Secrets are stored encrypted, never shown again, and a
 * blank input keeps the stored value. A blank plain field falls back to the .env value.
 */
class PaymentSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/payments';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Thanh toán';

    protected static ?string $title = 'Cổng thanh toán';

    /**
     * Gateway => [plain credential keys, secret keys, endpoint key].
     */
    private const GATEWAYS = [
        'payos' => ['label' => 'PayOS (QR chuyển khoản tự động)', 'plain' => ['client_id', 'endpoint'], 'secret' => ['api_key', 'checksum_key']],
        'vnpay' => ['label' => 'VNPAY', 'plain' => ['tmn_code', 'url'], 'secret' => ['hash_secret']],
        'momo' => ['label' => 'MoMo', 'plain' => ['partner_code', 'endpoint'], 'secret' => ['access_key', 'secret_key']],
        'zalopay' => ['label' => 'ZaloPay', 'plain' => ['app_id', 'endpoint'], 'secret' => ['key1', 'key2']],
    ];

    private const FIELD_LABELS = [
        'client_id' => 'Client ID', 'api_key' => 'API key', 'checksum_key' => 'Checksum key',
        'tmn_code' => 'Mã website (TMN code)', 'hash_secret' => 'Chuỗi bí mật (Hash secret)', 'url' => 'URL thanh toán',
        'partner_code' => 'Partner code', 'access_key' => 'Access key', 'secret_key' => 'Secret key',
        'app_id' => 'App ID', 'key1' => 'Key 1', 'key2' => 'Key 2', 'endpoint' => 'API endpoint',
    ];

    protected function stringKeys(): array
    {
        return ['bank.name', 'bank.bin', 'bank.account_number', 'bank.account_name'];
    }

    protected function nullableKeys(): array
    {
        $keys = [];

        foreach (self::GATEWAYS as $code => $gateway) {
            foreach ($gateway['plain'] as $key) {
                $keys[] = "payment.$code.$key";
            }
        }

        return $keys;
    }

    protected function boolKeys(): array
    {
        return array_map(static fn (string $code): string => "payment.$code.enabled", ['cod', 'bank_transfer', 'installment', ...array_keys(self::GATEWAYS)]);
    }

    protected function secretKeys(): array
    {
        $keys = ['payment.bank_transfer.webhook_secret'];

        foreach (self::GATEWAYS as $code => $gateway) {
            foreach ($gateway['secret'] as $key) {
                $keys[] = "payment.$code.$key";
            }
        }

        return $keys;
    }

    /**
     * The switch shows what the checkout really does: the stored value, else the .env flag.
     */
    protected function boolValue(string $key): bool
    {
        [, $gateway] = explode('.', $key);

        return app(PaymentConfig::class)->enabled($gateway);
    }

    /**
     * Plain credentials start empty when nothing is stored: the .env value stays the fallback.
     *
     * @return array<string, mixed>
     */
    protected function currentValues(): array
    {
        $values = parent::currentValues();

        foreach ($this->nullableKeys() as $key) {
            if (! Settings::has($key)) {
                Arr::set($values, $key, null);
            }
        }

        return $values;
    }

    public function form(Schema $schema): Schema
    {
        $sections = [
            Callout::make('Bảo mật thông tin')->description('Khoá bí mật được mã hoá khi lưu và không bao giờ hiển thị lại. Để trống ô bí mật để giữ giá trị đang lưu. Ô thông tin thường để trống sẽ dùng giá trị trong file .env (mặc định là môi trường thử nghiệm của cổng).')->warning()->columnSpanFull(),
            Section::make('Phương thức cơ bản')->columns(2)->columnSpanFull()->schema([
                Toggle::make('payment.cod.enabled')->label('Thanh toán khi nhận hàng (COD)')->inline(false),
                Toggle::make('payment.installment.enabled')->label('Trả góp (yêu cầu qua form)')->inline(false),
                Toggle::make('payment.bank_transfer.enabled')->label('Chuyển khoản ngân hàng (VietQR)')->inline(false),
                TextInput::make('payment.bank_transfer.webhook_secret')->label('Khoá webhook ngân hàng (SePay…)')->password()->autocomplete('new-password')->maxLength(255)
                    ->placeholder(fn (): string => static::secretPlaceholder('payment.bank_transfer.webhook_secret', 'payment.bank_transfer.webhook_secret'))
                    ->helperText('Địa chỉ nhận webhook: '.url('/webhooks/bank-transfer')),
            ]),
            Section::make('Tài khoản nhận chuyển khoản (VietQR)')->columns(2)->columnSpanFull()->schema([
                TextInput::make('bank.name')->label('Tên ngân hàng')->required()->maxLength(100),
                TextInput::make('bank.bin')->label('Mã BIN ngân hàng')->required()->regex('/^\d{6}$/')->validationMessages(['regex' => 'Mã BIN gồm 6 chữ số (Vietcombank 970436, MB 970422…).']),
                TextInput::make('bank.account_number')->label('Số tài khoản')->required()->regex('/^\d{6,20}$/')->validationMessages(['regex' => 'Số tài khoản gồm 6–20 chữ số.']),
                TextInput::make('bank.account_name')->label('Tên chủ tài khoản')->required()->maxLength(100)->helperText('Viết hoa, không dấu.'),
            ]),
        ];

        foreach (self::GATEWAYS as $code => $gateway) {
            $fields = [Toggle::make("payment.$code.enabled")->label('Bật '.$gateway['label'])->inline(false)->columnSpanFull()];

            foreach ($gateway['plain'] as $key) {
                $input = TextInput::make("payment.$code.$key")->label(self::FIELD_LABELS[$key])->maxLength(500)->placeholder((string) config("payment.$code.$key"));

                $fields[] = in_array($key, ['url', 'endpoint'], true)
                    ? $input->url()->regex('~^https://~i')->validationMessages(['regex' => 'Địa chỉ phải dùng https://.'])
                    : $input;
            }

            foreach ($gateway['secret'] as $key) {
                $fields[] = TextInput::make("payment.$code.$key")->label(self::FIELD_LABELS[$key])->password()->autocomplete('new-password')->maxLength(500)
                    ->placeholder(fn (): string => static::secretPlaceholder("payment.$code.$key", "payment.$code.$key"));
            }

            $sections[] = Section::make($gateway['label'])
                ->description('Địa chỉ IPN / callback: '.url("/payment/$code/ipn").' · địa chỉ quay lại: '.url("/payment/$code/return"))
                ->columns(2)->columnSpanFull()->collapsible()->schema($fields);
        }

        return $schema->components($sections);
    }
}
