<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\Signing\PayosSignature;
use PHPUnit\Framework\TestCase;

class PayosSignatureTest extends TestCase
{
    private const KEY = 'testpayoschecksumkey0123456789abcdef';

    /**
     * @return array<string, mixed>
     */
    private function webhookData(): array
    {
        // Not sorted on purpose.
        return [
            'orderCode' => 261129123456789,
            'amount' => 27990000,
            'description' => 'DH2611294F7K2',
            'accountNumber' => '12345678',
            'reference' => 'TF230204212323',
            'transactionDateTime' => '2026-11-29 10:35:12',
            'currency' => 'VND',
            'paymentLinkId' => '124c33293c43417ab7879e14c8d9eb18',
            'code' => '00',
            'desc' => 'Thành công',
            'counterAccountBankId' => '',
            'counterAccountBankName' => '',
            'counterAccountName' => '',
            'counterAccountNumber' => '',
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ];
    }

    public function test_create_signature_matches_the_openssl_vector(): void
    {
        $request = [
            'orderCode' => 261129123456789,
            'amount' => 27990000,
            'description' => 'DH2611294F7K2',
            'returnUrl' => 'https://toshiko.test/payment/payos/return',
            'cancelUrl' => 'https://toshiko.test/payment/payos/return?cancel=1',
            'expiredAt' => 1795921200,
        ];

        $this->assertSame(
            'amount=27990000&cancelUrl=https://toshiko.test/payment/payos/return?cancel=1&description=DH2611294F7K2'
            .'&orderCode=261129123456789&returnUrl=https://toshiko.test/payment/payos/return',
            PayosSignature::createData($request),
        );

        // printf '%s' "<data>" | openssl dgst -sha256 -hmac "<checksum key>"
        $expected = 'e1e396975ef10d1a10ac004cab945521f4d69ec049805ddc6fd83f9aa258a8e7';

        $this->assertSame($expected, PayosSignature::signCreate($request, self::KEY));
        $this->assertSame(hash_hmac('sha256', PayosSignature::createData($request), self::KEY), $expected);
    }

    public function test_webhook_data_is_sorted_by_key_and_joined_as_query_string(): void
    {
        $this->assertSame(
            'accountNumber=12345678&amount=27990000&code=00&counterAccountBankId=&counterAccountBankName='
            .'&counterAccountName=&counterAccountNumber=&currency=VND&desc=Thành công&description=DH2611294F7K2'
            .'&orderCode=261129123456789&paymentLinkId=124c33293c43417ab7879e14c8d9eb18&reference=TF230204212323'
            .'&transactionDateTime=2026-11-29 10:35:12&virtualAccountName=&virtualAccountNumber=',
            PayosSignature::objectData($this->webhookData()),
        );
    }

    public function test_webhook_signature_matches_the_openssl_vector_and_verifies(): void
    {
        $expected = 'fef62ab2166a6d5406151f648b3948b6579e95e5a1fad0418128ef0eedfdf225';

        $this->assertSame($expected, PayosSignature::signObject($this->webhookData(), self::KEY));
        $this->assertTrue(PayosSignature::verifyObject($this->webhookData(), $expected, self::KEY));
    }

    public function test_null_and_undefined_values_count_as_empty_strings(): void
    {
        $withNulls = ['counterAccountName' => null, 'counterAccountBankId' => 'null', 'virtualAccountName' => 'undefined'] + $this->webhookData();

        $this->assertSame(
            PayosSignature::signObject($this->webhookData(), self::KEY),
            PayosSignature::signObject($withNulls, self::KEY),
        );
    }

    public function test_nested_lists_are_json_encoded_with_sorted_item_keys(): void
    {
        $data = ['b' => 1, 'items' => [['name' => 'Ghế massage', 'b' => 2, 'a' => true]], 'a' => false];

        $this->assertSame('a=false&b=1&items=[{"a":true,"b":2,"name":"Ghế massage"}]', PayosSignature::objectData($data));
    }

    public function test_verification_rejects_tampering_wrong_key_and_malformed_input(): void
    {
        $signature = PayosSignature::signObject($this->webhookData(), self::KEY);

        $this->assertFalse(PayosSignature::verifyObject(['amount' => 1000] + $this->webhookData(), $signature, self::KEY));
        $this->assertFalse(PayosSignature::verifyObject($this->webhookData() + ['extra' => 'x'], $signature, self::KEY));
        $this->assertFalse(PayosSignature::verifyObject($this->webhookData(), $signature, 'wrong-key'));
        $this->assertFalse(PayosSignature::verifyObject($this->webhookData(), '', self::KEY));
        $this->assertFalse(PayosSignature::verifyObject($this->webhookData(), null, self::KEY));
        $this->assertFalse(PayosSignature::verifyObject(null, $signature, self::KEY));
        $this->assertFalse(PayosSignature::verifyObject([], $signature, self::KEY));
        $this->assertFalse(PayosSignature::verifyObject($this->webhookData(), $signature, ''));
    }
}
