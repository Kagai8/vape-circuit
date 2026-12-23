<?php

namespace App\Services\Sms;

class SmsPhone
{
    public static function normalize(?string $phone): ?string
    {
        $value = trim((string) $phone);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '+')) {
            $digits = (string) preg_replace('/\D+/', '', $value);

            return preg_match('/^[1-9]\d{9,14}$/', $digits) === 1 ? '+'.$digits : null;
        }

        $digits = (string) preg_replace('/\D+/', '', $value);

        if (str_starts_with($digits, '254')) {
            $normalized = '+'.$digits;
        } elseif (str_starts_with($digits, '0')) {
            $normalized = '+254'.substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $normalized = '+254'.$digits;
        } else {
            $normalized = null;
        }

        if ($normalized === null || preg_match('/^\+[1-9]\d{9,14}$/', $normalized) !== 1) {
            return null;
        }

        return $normalized;
    }

    /**
     * @return array{length: int, segments: int, encoding: string}
     */
    public static function segments(string $message): array
    {
        $length = mb_strlen($message, 'UTF-8');

        if ($length === 0) {
            return ['length' => 0, 'segments' => 0, 'encoding' => 'GSM-7'];
        }

        $gsm = preg_match('/^[A-Za-z0-9@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿^{}\[\]~|€\r\n]*$/u', $message) === 1;
        $single = $gsm ? 160 : 70;
        $multi = $gsm ? 153 : 67;
        $segments = $length <= $single ? 1 : (int) ceil($length / $multi);

        return [
            'length' => $length,
            'segments' => $segments,
            'encoding' => $gsm ? 'GSM-7' : 'UCS-2',
        ];
    }
}
