<?php

namespace App\Services\Payment\BankTransfer;

use App\Support\Vn;
use InvalidArgumentException;

/**
 * Builds the text of a VietQR code (NAPAS 247 transfer to an account), which is
 * an EMVCo merchant-presented QR payload: a sequence of tag-length-value fields
 * closed by a CRC.
 *
 *     00 02 "01"                      payload format indicator
 *     01 02 "12"                      point of initiation: 12 = dynamic (has an amount), 11 = static
 *     38 .. merchant account information
 *          00 10 "A000000727"         NAPAS GUID
 *          01 .. beneficiary: 00 06 <acquirer BIN>, 01 .. <account number>
 *          02 08 "QRIBFTTA"           service: transfer to an account
 *     53 03 "704"                     currency VND
 *     54 .. <amount>                  only when an amount is given
 *     58 02 "VN"
 *     62 .. additional data: 08 .. <transfer content>
 *     63 04 <CRC-16/CCITT-FALSE of everything before, including "6304">
 */
final class VietQrPayload
{
    public const GUID = 'A000000727';

    public const SERVICE_TO_ACCOUNT = 'QRIBFTTA';

    public const CURRENCY_VND = '704';

    /**
     * Longest transfer content the purpose field takes.
     */
    public const MAX_CONTENT_LENGTH = 50;

    /**
     * @param  string  $bin  6-digit acquirer id of the bank (e.g. 970436 = Vietcombank)
     * @param  string  $accountNumber  beneficiary account
     * @param  int|null  $amount  VND; null or 0 gives a static QR without amount
     * @param  string|null  $content  transfer content; reduced to plain ASCII
     *
     * @throws InvalidArgumentException when the bank id or the account number is unusable
     */
    public static function build(string $bin, string $accountNumber, ?int $amount = null, ?string $content = null): string
    {
        $bin = trim($bin);
        $accountNumber = preg_replace('/\s+/', '', $accountNumber) ?? '';

        if (preg_match('/^\d{6}$/', $bin) !== 1) {
            throw new InvalidArgumentException('Mã BIN ngân hàng phải gồm đúng 6 chữ số.');
        }

        if (preg_match('/^[A-Za-z0-9]{1,19}$/', $accountNumber) !== 1) {
            throw new InvalidArgumentException('Số tài khoản nhận chuyển khoản không hợp lệ.');
        }

        $hasAmount = $amount !== null && $amount > 0;

        $beneficiary = self::tlv('00', $bin).self::tlv('01', $accountNumber);

        $merchantAccount = self::tlv('00', self::GUID)
            .self::tlv('01', $beneficiary)
            .self::tlv('02', self::SERVICE_TO_ACCOUNT);

        $payload = self::tlv('00', '01')
            .self::tlv('01', $hasAmount ? '12' : '11')
            .self::tlv('38', $merchantAccount)
            .self::tlv('53', self::CURRENCY_VND);

        if ($hasAmount) {
            $payload .= self::tlv('54', (string) $amount);
        }

        $payload .= self::tlv('58', 'VN');

        $content = self::sanitizeContent($content);

        if ($content !== '') {
            $payload .= self::tlv('62', self::tlv('08', $content));
        }

        $payload .= '6304';

        return $payload.self::crc($payload);
    }

    /**
     * One tag-length-value field: 2-char tag, 2-digit length, value.
     */
    public static function tlv(string $tag, string $value): string
    {
        $length = strlen($value);

        if (preg_match('/^\d{2}$/', $tag) !== 1) {
            throw new InvalidArgumentException("Thẻ TLV [{$tag}] không hợp lệ.");
        }

        if ($length < 1 || $length > 99) {
            throw new InvalidArgumentException("Giá trị của thẻ [{$tag}] phải dài từ 1 đến 99 ký tự.");
        }

        return $tag.str_pad((string) $length, 2, '0', STR_PAD_LEFT).$value;
    }

    /**
     * CRC-16/CCITT-FALSE (polynomial 0x1021, initial value 0xFFFF, no reflection,
     * no final XOR) as 4 upper-case hex characters.
     */
    public static function crc(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0
                    ? (($crc << 1) ^ 0x1021) & 0xFFFF
                    : ($crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * True when the text ends with the right CRC for what precedes it.
     */
    public static function hasValidCrc(string $payload): bool
    {
        if (strlen($payload) < 8 || substr($payload, -8, 4) !== '6304') {
            return false;
        }

        return hash_equals(self::crc(substr($payload, 0, -4)), strtoupper(substr($payload, -4)));
    }

    /**
     * Split a payload (or the value of a nested field) into tag => value.
     *
     * @return array<string, string>
     */
    public static function parse(string $payload): array
    {
        $fields = [];
        $offset = 0;
        $total = strlen($payload);

        while ($offset + 4 <= $total) {
            $tag = substr($payload, $offset, 2);
            $length = (int) substr($payload, $offset + 2, 2);
            $fields[$tag] = substr($payload, $offset + 4, $length);
            $offset += 4 + $length;
        }

        return $fields;
    }

    /**
     * Bank apps only accept unaccented letters, digits, spaces and a little punctuation.
     */
    public static function sanitizeContent(?string $content): string
    {
        $content = Vn::unaccent((string) $content);
        $content = preg_replace('/[^A-Za-z0-9 .\-]/', ' ', $content) ?? '';
        $content = trim((string) preg_replace('/\s+/', ' ', $content));

        return substr($content, 0, self::MAX_CONTENT_LENGTH);
    }
}
