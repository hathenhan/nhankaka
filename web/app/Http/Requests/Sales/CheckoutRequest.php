<?php

namespace App\Http\Requests\Sales;

use App\Enums\PaymentOption;
use App\Services\Payment\PaymentManager;
use App\Services\Sales\CheckoutData;
use App\Support\Attribution;
use App\Support\Provinces;
use App\Support\Vn;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * POST /thanh-toan. Validates what the customer typed and chose; amounts are
 * never part of the form (hidden price or total fields are simply not read).
 * `website` is the honeypot. {@see self::toData()} gives the explicit DTO the
 * order is built from.
 */
class CheckoutRequest extends SalesRequest
{
    /**
     * Gateways that are never offered on the checkout page (they have their own flow).
     */
    public const EXCLUDED_GATEWAYS = ['installment'];

    protected function prepareForValidation(): void
    {
        $taxCode = $this->trimmed('company_tax_code');

        $this->merge([
            'customer_name' => $this->trimmed('customer_name'),
            'customer_phone' => $this->trimmed('customer_phone'),
            'customer_email' => $this->trimmed('customer_email') === null ? null : mb_strtolower((string) $this->trimmed('customer_email')),
            'ward' => $this->trimmed('ward'),
            'address_line' => $this->trimmed('address_line'),
            'note' => is_string($this->input('note')) && trim($this->input('note')) !== '' ? trim($this->input('note')) : null,
            'wants_vat_invoice' => $this->boolean('wants_vat_invoice'),
            'company_name' => $this->trimmed('company_name'),
            'company_tax_code' => $taxCode === null ? null : str_replace([' ', '-', '.'], '', $taxCode),
            'company_address' => $this->trimmed('company_address'),
            'payment_option' => $this->input('payment_option') ?: PaymentOption::Full->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $gateways = array_diff(array_keys(app(PaymentManager::class)->enabled()), self::EXCLUDED_GATEWAYS);

        return [
            'checkout_token' => ['required', 'string', 'size:40'],
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! Vn::isValidPhone($value)) {
                    $fail('Số điện thoại không hợp lệ. Vui lòng nhập số di động Việt Nam, ví dụ 0912 345 678.');
                }
            }],
            'customer_email' => ['nullable', 'string', 'email', 'max:190'],
            'province_code' => ['required', 'string', Rule::in(Provinces::codes())],
            'ward' => ['required', 'string', 'max:120'],
            'address_line' => ['required', 'string', 'min:4', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'wants_vat_invoice' => ['boolean'],
            'company_name' => ['nullable', 'required_if:wants_vat_invoice,true', 'string', 'max:255'],
            'company_tax_code' => ['nullable', 'required_if:wants_vat_invoice,true', 'string', 'regex:/^(\d{10}|\d{13})$/'],
            'company_address' => ['nullable', 'required_if:wants_vat_invoice,true', 'string', 'max:255'],
            'payment_option' => ['required', Rule::enum(PaymentOption::class)],
            'payment_method' => ['required', 'string', Rule::in($gateways)],
            'agree' => ['accepted'],
            // What the page showed as the order total: compared with the real total, never used as a price.
            'expected_total' => ['nullable', 'integer', 'min:0'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'checkout_token.*' => 'Phiên đặt hàng đã hết hạn. Vui lòng kiểm tra lại thông tin và bấm Đặt hàng lần nữa.',
            'customer_name.required' => 'Vui lòng nhập họ và tên người nhận.',
            'customer_phone.required' => 'Vui lòng nhập số điện thoại.',
            'customer_email.email' => 'Email không hợp lệ.',
            'province_code.*' => 'Vui lòng chọn tỉnh / thành phố.',
            'ward.required' => 'Vui lòng nhập phường / xã.',
            'address_line.required' => 'Vui lòng nhập địa chỉ nhận hàng.',
            'address_line.min' => 'Địa chỉ nhận hàng quá ngắn.',
            'company_name.required_if' => 'Vui lòng nhập tên công ty để xuất hoá đơn.',
            'company_tax_code.required_if' => 'Vui lòng nhập mã số thuế.',
            'company_tax_code.regex' => 'Mã số thuế gồm 10 hoặc 13 chữ số.',
            'company_address.required_if' => 'Vui lòng nhập địa chỉ công ty.',
            'payment_option.*' => 'Hình thức thanh toán không hợp lệ.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ hoặc đang tạm ngưng.',
            'agree.accepted' => 'Vui lòng đồng ý với điều khoản mua hàng để tiếp tục.',
            'expected_total.*' => 'Phiên đặt hàng đã hết hạn. Vui lòng kiểm tra lại thông tin và bấm Đặt hàng lần nữa.',
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }

    public function paymentOption(): PaymentOption
    {
        return PaymentOption::tryFrom((string) $this->input('payment_option')) ?? PaymentOption::Full;
    }

    /**
     * The validated choices as an explicit DTO. The customer id comes from the
     * session guard and the attribution from the session, never from the form.
     */
    public function toData(): CheckoutData
    {
        $data = $this->validated();
        $invoice = (bool) $data['wants_vat_invoice'];
        $customerId = Auth::guard('customer')->id();

        return new CheckoutData(
            token: $data['checkout_token'],
            customerName: $data['customer_name'],
            customerPhone: (string) Vn::normalizePhone($data['customer_phone']),
            customerEmail: $data['customer_email'] ?? null,
            provinceCode: $data['province_code'],
            ward: $data['ward'] ?? null,
            addressLine: $data['address_line'],
            note: $data['note'] ?? null,
            wantsVatInvoice: $invoice,
            companyName: $invoice ? ($data['company_name'] ?? null) : null,
            companyTaxCode: $invoice ? ($data['company_tax_code'] ?? null) : null,
            companyAddress: $invoice ? ($data['company_address'] ?? null) : null,
            paymentMethod: $data['payment_method'],
            paymentOption: PaymentOption::from($data['payment_option']),
            customerId: $customerId === null ? null : (int) $customerId,
            attribution: Attribution::for($this)->toArray(),
            expectedTotal: isset($data['expected_total']) ? (int) $data['expected_total'] : null,
        );
    }
}
