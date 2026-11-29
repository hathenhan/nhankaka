<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\BankTransfer\VietQrPayload;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VietQrPayloadTest extends TestCase
{
    public function test_crc_matches_the_standard_check_value(): void
    {
        // CRC-16/CCITT-FALSE("123456789") = 0x29B1
        $this->assertSame('29B1', VietQrPayload::crc('123456789'));
        $this->assertSame('FFFF', VietQrPayload::crc(''));
        $this->assertSame('B915', VietQrPayload::crc('A'));
    }

    public function test_crc_is_always_four_upper_case_hex_characters(): void
    {
        foreach (['', 'a', '00020101', str_repeat('x', 200), "\x00\x00"] as $data) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{4}$/', VietQrPayload::crc($data));
        }
    }

    public function test_tlv_encodes_tag_length_and_value(): void
    {
        $this->assertSame('000201', VietQrPayload::tlv('00', '01'));
        $this->assertSame('0010A000000727', VietQrPayload::tlv('00', 'A000000727'));
        $this->assertSame('0208QRIBFTTA', VietQrPayload::tlv('02', 'QRIBFTTA'));
        $this->assertSame('5499'.str_repeat('9', 99), VietQrPayload::tlv('54', str_repeat('9', 99)));
    }

    public function test_tlv_rejects_values_that_do_not_fit(): void
    {
        foreach ([['00', ''], ['00', str_repeat('1', 100)], ['0', '1'], ['AB', '1']] as [$tag, $value]) {
            try {
                VietQrPayload::tlv($tag, $value);
                $this->fail("tlv({$tag}) should have been rejected");
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_dynamic_payload_matches_the_reference_vector(): void
    {
        // Built field by field and check-summed with Python's binascii.crc_hqx(data, 0xFFFF).
        $expected = '000201'.'010212'
            .'3854'.'0010A000000727'.'0124'.'0006970436'.'01101062266999'.'0208QRIBFTTA'
            .'5303704'.'540827990000'.'5802VN'
            .'6217'.'0813DH2511294F7K2'
            .'6304'.'5609';

        $this->assertSame($expected, VietQrPayload::build('970436', '1062266999', 27_990_000, 'DH2511294F7K2'));
        $this->assertTrue(VietQrPayload::hasValidCrc($expected));
    }

    public function test_payload_structure_field_by_field(): void
    {
        $payload = VietQrPayload::build('970436', '1062266999', 5_000_000, 'DH2511294F7K2');
        $fields = VietQrPayload::parse($payload);

        // PHP turns numeric keys such as "38" into integers; compare them as text.
        $this->assertSame(['00', '01', '38', '53', '54', '58', '62', '63'], array_map('strval', array_keys($fields)));
        $this->assertStringStartsWith('000201010212', $payload);
        $this->assertSame('01', $fields['00']);
        $this->assertSame('12', $fields['01'], 'dynamic QR because it carries an amount');
        $this->assertSame('704', $fields['53']);
        $this->assertSame('5000000', $fields['54']);
        $this->assertSame('VN', $fields['58']);

        $merchant = VietQrPayload::parse($fields['38']);
        $this->assertSame(['00', '01', '02'], array_keys($merchant));
        $this->assertSame('A000000727', $merchant['00']);
        $this->assertSame('QRIBFTTA', $merchant['02']);
        $this->assertSame(['00' => '970436', '01' => '1062266999'], VietQrPayload::parse($merchant['01']));

        $this->assertSame(['08' => 'DH2511294F7K2'], VietQrPayload::parse($fields['62']));

        // CRC over everything up to and including "6304".
        $this->assertSame('6304', substr($payload, -8, 4));
        $this->assertSame(VietQrPayload::crc(substr($payload, 0, -4)), $fields['63']);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}$/', $fields['63']);
    }

    public function test_without_amount_the_qr_is_static_and_has_no_amount_field(): void
    {
        foreach ([null, 0] as $amount) {
            $fields = VietQrPayload::parse(VietQrPayload::build('970436', '1062266999', $amount, 'DH2511294F7K2'));

            $this->assertSame('11', $fields['01']);
            $this->assertArrayNotHasKey('54', $fields);
        }
    }

    public function test_without_content_there_is_no_additional_data_field(): void
    {
        $payload = VietQrPayload::build('970436', '1062266999', 100_000);

        $this->assertArrayNotHasKey('62', VietQrPayload::parse($payload));
        $this->assertTrue(VietQrPayload::hasValidCrc($payload));
    }

    public function test_content_is_reduced_to_plain_ascii_and_cut_to_fifty_characters(): void
    {
        $this->assertSame('Thanh toan don hang DH251129-4F7K2', VietQrPayload::sanitizeContent('  Thanh toán   đơn hàng #DH251129-4F7K2! '));
        $this->assertSame('', VietQrPayload::sanitizeContent(null));
        $this->assertSame(50, strlen(VietQrPayload::sanitizeContent(str_repeat('Đơn hàng ', 20))));

        $fields = VietQrPayload::parse(VietQrPayload::build('970436', '1062266999', 1000, 'Cọc đơn DH251129-4F7K2'));

        $this->assertSame(['08' => 'Coc don DH251129-4F7K2'], VietQrPayload::parse($fields['62']));
    }

    public function test_account_numbers_may_contain_letters_and_spaces_are_dropped(): void
    {
        $merchant = VietQrPayload::parse(VietQrPayload::parse(VietQrPayload::build('970422', ' VQRQ0001 abcd ', 1000))['38']);

        $this->assertSame(['00' => '970422', '01' => 'VQRQ0001abcd'], VietQrPayload::parse($merchant['01']));
    }

    public function test_an_unusable_bank_id_or_account_is_rejected(): void
    {
        foreach ([['97043', '123'], ['9704366', '123'], ['abcdef', '123'], ['970436', ''], ['970436', str_repeat('1', 20)], ['970436', '12-34']] as [$bin, $account]) {
            try {
                VietQrPayload::build($bin, $account, 1000);
                $this->fail("[{$bin}] [{$account}] should have been rejected");
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_has_valid_crc_detects_a_changed_payload(): void
    {
        $payload = VietQrPayload::build('970436', '1062266999', 27_990_000, 'DH2511294F7K2');

        $this->assertTrue(VietQrPayload::hasValidCrc($payload));
        $this->assertFalse(VietQrPayload::hasValidCrc(str_replace('27990000', '17990000', $payload)));
        $this->assertFalse(VietQrPayload::hasValidCrc('6304'));
        $this->assertFalse(VietQrPayload::hasValidCrc(''));
    }
}
