<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\Signing\ZalopaySignature;
use PHPUnit\Framework\TestCase;

class ZalopaySignatureTest extends TestCase
{
    private const KEY1 = 'TestZaloKey1-0123456789abcdefgh';

    private const KEY2 = 'TestZaloKey2-0123456789abcdefgh';

    private const CALLBACK_DATA = '{"app_id":2553,"app_trans_id":"261129_DH2611294F7K2PABCD","app_time":1795919400000,"app_user":"toshiko","amount":27990000,"embed_data":"{}","item":"[]","zp_trans_id":261129000000123,"server_time":1795919712000,"channel":38,"merchant_user_id":"","user_fee_amount":0,"discount_amount":0}';

    public function test_create_mac_matches_the_openssl_vector(): void
    {
        $order = [
            'app_id' => 2553,
            'app_trans_id' => '261129_DH2611294F7K2PABCD',
            'app_user' => 'toshiko',
            'amount' => 27990000,
            'app_time' => 1795919400000,
            'embed_data' => '{"redirecturl":"https://toshiko.test/payment/zalopay/return"}',
            'item' => '[]',
            'description' => 'not part of the mac',
        ];

        // printf '%s' '2553|261129_DH2611294F7K2PABCD|toshiko|27990000|1795919400000|{"redirecturl":"…"}|[]' | openssl dgst -sha256 -hmac "<key1>"
        $expected = '779b08833a3507baae4eaf086aef2d2ee31532311adf42df662f50801deae76d';

        $this->assertSame($expected, ZalopaySignature::signCreate($order, self::KEY1));
        $this->assertSame(
            hash_hmac('sha256', '2553|261129_DH2611294F7K2PABCD|toshiko|27990000|1795919400000|{"redirecturl":"https://toshiko.test/payment/zalopay/return"}|[]', self::KEY1),
            $expected,
        );
        $this->assertNotSame($expected, ZalopaySignature::signCreate(['amount' => 1] + $order, self::KEY1));
    }

    public function test_query_mac_matches_the_openssl_vector(): void
    {
        $this->assertSame(
            'ec5100912ff5766ad4c54b2173801f1ba8da37abe5ff45fa7ceea183ee1009db',
            ZalopaySignature::signQuery('2553', '261129_DH2611294F7K2PABCD', self::KEY1),
        );
    }

    public function test_callback_mac_is_the_hmac_of_the_raw_data_string_with_key2(): void
    {
        $expected = '5c72ddb29f2b7a40ff5b467e058ebadb88f5f1a88d284454167022118d7af128';

        $this->assertSame($expected, ZalopaySignature::signCallback(self::CALLBACK_DATA, self::KEY2));
        $this->assertSame(hash_hmac('sha256', self::CALLBACK_DATA, self::KEY2), $expected);
        $this->assertTrue(ZalopaySignature::verifyCallback(self::CALLBACK_DATA, $expected, self::KEY2));
        $this->assertTrue(ZalopaySignature::verifyCallback(self::CALLBACK_DATA, strtoupper($expected), self::KEY2));
    }

    public function test_callback_verification_rejects_tampering_and_the_wrong_key(): void
    {
        $mac = ZalopaySignature::signCallback(self::CALLBACK_DATA, self::KEY2);

        $this->assertFalse(ZalopaySignature::verifyCallback(str_replace('27990000', '1000', self::CALLBACK_DATA), $mac, self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyCallback(self::CALLBACK_DATA.' ', $mac, self::KEY2), 'whitespace changes the mac');
        $this->assertFalse(ZalopaySignature::verifyCallback(self::CALLBACK_DATA, $mac, self::KEY1), 'key1 does not verify callbacks');
        $this->assertFalse(ZalopaySignature::verifyCallback(self::CALLBACK_DATA, '', self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyCallback(null, $mac, self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyCallback(['a' => 1], $mac, self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyCallback(self::CALLBACK_DATA, $mac, ''));
    }

    public function test_redirect_checksum_matches_the_openssl_vector_and_verifies(): void
    {
        $query = [
            'appid' => '2553',
            'apptransid' => '261129_DH2611294F7K2PABCD',
            'pmcid' => '38',
            'bankcode' => 'CC',
            'amount' => '27990000',
            'discountamount' => '0',
            'status' => '1',
        ];

        // printf '%s' '2553|261129_DH2611294F7K2PABCD|38|CC|27990000|0|1' | openssl dgst -sha256 -hmac "<key2>"
        $expected = 'a00022ab26be9413dca9d7597ea1b1e9130392e6974724b408f5c481676e7e64';

        $this->assertSame($expected, ZalopaySignature::signRedirect($query, self::KEY2));
        $this->assertTrue(ZalopaySignature::verifyRedirect($query + ['checksum' => $expected], self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyRedirect(['status' => '-49'] + $query + ['checksum' => $expected], self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyRedirect($query, self::KEY2));
        $this->assertFalse(ZalopaySignature::verifyRedirect($query + ['checksum' => $expected], ''));
    }

    public function test_a_missing_bank_code_signs_as_an_empty_field(): void
    {
        $query = ['appid' => '2553', 'apptransid' => 'x', 'pmcid' => '38', 'amount' => '1000', 'discountamount' => '0', 'status' => '1'];

        $this->assertSame(hash_hmac('sha256', '2553|x|38||1000|0|1', self::KEY2), ZalopaySignature::signRedirect($query, self::KEY2));
    }
}
