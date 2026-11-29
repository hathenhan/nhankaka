<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\Signing\VnpaySignature;
use PHPUnit\Framework\TestCase;

class VnpaySignatureTest extends TestCase
{
    private const SECRET = 'VNPAYTESTSECRET0123456789ABCDEFGH';

    /**
     * @return array<string, string>
     */
    private function payParams(): array
    {
        // Deliberately not in alphabetical order: signing must sort.
        return [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => 'TOSHIKO1',
            'vnp_Amount' => '2799000000',
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => 'DH2611294F7K2PABCD',
            'vnp_OrderInfo' => 'Thanh toan don hang DH261129-4F7K2',
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => 'https://toshiko.test/payment/vnpay/return',
            'vnp_IpAddr' => '203.0.113.9',
            'vnp_CreateDate' => '20261129103000',
            'vnp_ExpireDate' => '20261129110000',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function ipnParams(): array
    {
        return [
            'vnp_Amount' => '2799000000',
            'vnp_BankCode' => 'NCB',
            'vnp_BankTranNo' => 'VNP14226112',
            'vnp_CardType' => 'ATM',
            'vnp_OrderInfo' => 'Thanh toan don hang DH261129-4F7K2',
            'vnp_PayDate' => '20261129103512',
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'TOSHIKO1',
            'vnp_TransactionNo' => '14226112',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => 'DH2611294F7K2PABCD',
        ];
    }

    public function test_hash_data_sorts_by_key_and_urlencodes_keys_and_values(): void
    {
        $this->assertSame(
            'vnp_Amount=2799000000&vnp_Command=pay&vnp_CreateDate=20261129103000&vnp_CurrCode=VND'
            .'&vnp_ExpireDate=20261129110000&vnp_IpAddr=203.0.113.9&vnp_Locale=vn'
            .'&vnp_OrderInfo=Thanh+toan+don+hang+DH261129-4F7K2&vnp_OrderType=other'
            .'&vnp_ReturnUrl=https%3A%2F%2Ftoshiko.test%2Fpayment%2Fvnpay%2Freturn'
            .'&vnp_TmnCode=TOSHIKO1&vnp_TxnRef=DH2611294F7K2PABCD&vnp_Version=2.1.0',
            VnpaySignature::hashData($this->payParams()),
        );
    }

    public function test_pay_signature_matches_the_openssl_vector(): void
    {
        // printf '%s' "<hash data>" | openssl dgst -sha512 -hmac "<secret>"
        $expected = '00054f3c97e1f96dc3f854cd4f453b2dba73488efd98dfbb49342d8b2232142a4bd0fb69444fe4644d3077be36a9efae187a5e98617f6550643693f0f769d9f7';

        $this->assertSame($expected, VnpaySignature::sign($this->payParams(), self::SECRET));
        $this->assertSame(
            hash_hmac('sha512', VnpaySignature::hashData($this->payParams()), self::SECRET),
            VnpaySignature::sign($this->payParams(), self::SECRET),
        );
        $this->assertSame(128, strlen($expected));
    }

    public function test_ipn_signature_matches_the_openssl_vector_and_verifies(): void
    {
        $expected = '4836ed4a16afb3fedd83462dce5c23e5328c1dda74c4fdd953e0fb145a9576a763ec9031e411df4060acd6048f7c6e128eba265758b1feb27bb4c07bbe62b926';

        $this->assertSame($expected, VnpaySignature::sign($this->ipnParams(), self::SECRET));

        $signed = $this->ipnParams() + ['vnp_SecureHash' => $expected, 'vnp_SecureHashType' => 'HMACSHA512'];

        $this->assertTrue(VnpaySignature::verify($signed, self::SECRET));
        $this->assertTrue(VnpaySignature::verify(['vnp_SecureHash' => strtoupper($expected)] + $signed, self::SECRET), 'hex case does not matter');
    }

    public function test_the_hash_parameters_and_foreign_parameters_are_not_signed(): void
    {
        $base = VnpaySignature::sign($this->ipnParams(), self::SECRET);

        $this->assertSame($base, VnpaySignature::sign($this->ipnParams() + [
            'vnp_SecureHash' => 'abc',
            'vnp_SecureHashType' => 'HMACSHA512',
            'utm_source' => 'zalo',
            'gateway' => 'vnpay',
        ], self::SECRET));
    }

    public function test_verification_fails_for_any_tampering(): void
    {
        $hash = VnpaySignature::sign($this->ipnParams(), self::SECRET);

        $this->assertFalse(VnpaySignature::verify(['vnp_Amount' => '100'] + $this->ipnParams() + ['vnp_SecureHash' => $hash], self::SECRET));
        $this->assertFalse(VnpaySignature::verify(['vnp_ResponseCode' => '24'] + $this->ipnParams() + ['vnp_SecureHash' => $hash], self::SECRET));
        $this->assertFalse(VnpaySignature::verify($this->ipnParams() + ['vnp_Extra' => '1', 'vnp_SecureHash' => $hash], self::SECRET));
        $this->assertFalse(VnpaySignature::verify($this->ipnParams() + ['vnp_SecureHash' => $hash], 'another-secret'));
        $this->assertFalse(VnpaySignature::verify($this->ipnParams() + ['vnp_SecureHash' => ''], self::SECRET));
        $this->assertFalse(VnpaySignature::verify($this->ipnParams(), self::SECRET), 'no hash at all');
        $this->assertFalse(VnpaySignature::verify($this->ipnParams() + ['vnp_SecureHash' => ['x']], self::SECRET));
        $this->assertFalse(VnpaySignature::verify($this->ipnParams() + ['vnp_SecureHash' => $hash], ''), 'an unconfigured secret never verifies');
    }

    public function test_empty_values_are_accepted_in_both_sample_conventions(): void
    {
        $params = $this->ipnParams() + ['vnp_BankTranNo2' => ''];

        // Java / C# samples: empty values are left out.
        $skipped = hash_hmac('sha512', VnpaySignature::hashData($this->ipnParams()), self::SECRET);
        // PHP sample: "key=" is part of the data.
        $kept = hash_hmac('sha512', VnpaySignature::hashData($params, keepEmpty: true), self::SECRET);

        $this->assertNotSame($skipped, $kept);
        $this->assertStringContainsString('vnp_BankTranNo2=&', VnpaySignature::hashData($params, keepEmpty: true));
        $this->assertTrue(VnpaySignature::verify($params + ['vnp_SecureHash' => $skipped], self::SECRET));
        $this->assertTrue(VnpaySignature::verify($params + ['vnp_SecureHash' => $kept], self::SECRET));
    }

    public function test_special_characters_are_encoded_like_php_urlencode(): void
    {
        $data = VnpaySignature::hashData(['vnp_OrderInfo' => 'a b&c=d/é~', 'vnp_A' => '1']);

        $this->assertSame('vnp_A=1&vnp_OrderInfo='.urlencode('a b&c=d/é~'), $data);
        $this->assertStringContainsString('a+b%26c%3Dd%2F', $data);
    }
}
