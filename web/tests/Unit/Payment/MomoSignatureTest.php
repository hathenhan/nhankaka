<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\Signing\MomoSignature;
use PHPUnit\Framework\TestCase;

class MomoSignatureTest extends TestCase
{
    private const ACCESS_KEY = 'TESTACCESSKEY01';

    private const SECRET_KEY = 'TestSecretKeyMomo0123456789abcdef';

    /**
     * @return array<string, mixed>
     */
    private function createRequest(): array
    {
        return [
            'partnerCode' => 'MOMOTEST01',
            'requestId' => 'DH2611294F7K2PABCD',
            'amount' => 27990000,
            'orderId' => 'DH2611294F7K2PABCD',
            'orderInfo' => 'Thanh toan don hang DH261129-4F7K2',
            'redirectUrl' => 'https://toshiko.test/payment/momo/return',
            'ipnUrl' => 'https://toshiko.test/payment/momo/ipn',
            'requestType' => 'captureWallet',
            'extraData' => '',
            'lang' => 'vi',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resultFields(): array
    {
        return [
            'partnerCode' => 'MOMOTEST01',
            'orderId' => 'DH2611294F7K2PABCD',
            'requestId' => 'DH2611294F7K2PABCD',
            'amount' => 27990000,
            'orderInfo' => 'Thanh toan don hang DH261129-4F7K2',
            'orderType' => 'momo_wallet',
            'transId' => 4088878653,
            'resultCode' => 0,
            'message' => 'Successful.',
            'payType' => 'qr',
            'responseTime' => 1795919712000,
            'extraData' => '',
        ];
    }

    public function test_create_raw_data_uses_the_documented_field_order(): void
    {
        $this->assertSame(
            'accessKey=TESTACCESSKEY01&amount=27990000&extraData=&ipnUrl=https://toshiko.test/payment/momo/ipn'
            .'&orderId=DH2611294F7K2PABCD&orderInfo=Thanh toan don hang DH261129-4F7K2&partnerCode=MOMOTEST01'
            .'&redirectUrl=https://toshiko.test/payment/momo/return&requestId=DH2611294F7K2PABCD&requestType=captureWallet',
            MomoSignature::rawData(MomoSignature::CREATE_FIELDS, ['accessKey' => self::ACCESS_KEY] + $this->createRequest()),
        );
    }

    public function test_create_signature_matches_the_openssl_vector(): void
    {
        // printf '%s' "<raw data>" | openssl dgst -sha256 -hmac "<secret key>"
        $expected = '651dca3646e4c14abb719fd03c4945a0004bd25477f6ddc92ebba03042523b70';

        $this->assertSame($expected, MomoSignature::signCreate($this->createRequest(), self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertSame(
            hash_hmac('sha256', MomoSignature::rawData(MomoSignature::CREATE_FIELDS, ['accessKey' => self::ACCESS_KEY] + $this->createRequest()), self::SECRET_KEY),
            $expected,
        );
    }

    public function test_result_signature_matches_the_openssl_vector_and_verifies(): void
    {
        $expected = 'ca381954f55f57fa896f14375ff70c61f8615347e0628618b508e943ea112856';

        $this->assertSame(
            'accessKey=TESTACCESSKEY01&amount=27990000&extraData=&message=Successful.&orderId=DH2611294F7K2PABCD'
            .'&orderInfo=Thanh toan don hang DH261129-4F7K2&orderType=momo_wallet&partnerCode=MOMOTEST01&payType=qr'
            .'&requestId=DH2611294F7K2PABCD&responseTime=1795919712000&resultCode=0&transId=4088878653',
            MomoSignature::rawData(MomoSignature::RESULT_FIELDS, ['accessKey' => self::ACCESS_KEY] + $this->resultFields()),
        );
        $this->assertSame($expected, MomoSignature::signResult($this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertTrue(MomoSignature::verifyResult($this->resultFields() + ['signature' => $expected], self::ACCESS_KEY, self::SECRET_KEY));
    }

    public function test_query_string_values_sign_like_json_numbers(): void
    {
        // The redirect carries the same fields as strings.
        $asStrings = array_map(static fn (mixed $value): string => (string) $value, $this->resultFields());

        $this->assertSame(
            MomoSignature::signResult($this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY),
            MomoSignature::signResult($asStrings, self::ACCESS_KEY, self::SECRET_KEY),
        );
        $this->assertSame(
            MomoSignature::signResult($this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY),
            MomoSignature::signResult(['amount' => 27990000.0, 'extraData' => null] + $this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY),
        );
    }

    public function test_verification_fails_for_tampering_wrong_keys_and_missing_signature(): void
    {
        $signature = MomoSignature::signResult($this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY);

        $this->assertFalse(MomoSignature::verifyResult(['amount' => 1000] + $this->resultFields() + ['signature' => $signature], self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertFalse(MomoSignature::verifyResult(['resultCode' => 0, 'transId' => 1] + $this->resultFields() + ['signature' => $signature], self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertFalse(MomoSignature::verifyResult($this->resultFields() + ['signature' => $signature], self::ACCESS_KEY, 'wrong'));
        $this->assertFalse(MomoSignature::verifyResult($this->resultFields() + ['signature' => $signature], 'wrong', self::SECRET_KEY));
        $this->assertFalse(MomoSignature::verifyResult($this->resultFields(), self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertFalse(MomoSignature::verifyResult($this->resultFields() + ['signature' => ['a']], self::ACCESS_KEY, self::SECRET_KEY));
        $this->assertFalse(MomoSignature::verifyResult($this->resultFields() + ['signature' => $signature], self::ACCESS_KEY, ''));
    }
}
