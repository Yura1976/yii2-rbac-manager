<?php

namespace yura1976\rbac\helpers;

/**
 * One-time codes from an authenticator app (TOTP, RFC 6238: HMAC-SHA1, 6 digits, 30 s step) for 2FA.
 * No dependencies: any app that understands otpauth://totp works (Google Authenticator, Yandex Key, Aegis…).
 */
class Totp
{
    const PERIOD = 30;
    const DIGITS = 6;
    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** a new secret: 160 bits in base32 (32 chars) */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /** code for a step; $key — key bytes (not base32) */
    public static function codeForKey(string $key, int $step, int $digits = self::DIGITS, string $algo = 'sha1'): string
    {
        $hash = hash_hmac($algo, pack('J', $step), $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0f;
        $bin = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string)($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function code(string $secret, int $step): string
    {
        return self::codeForKey(self::base32Decode($secret), $step);
    }

    /**
     * Check a code: the current step and the neighbours (±$window — the phone clock may be fast or slow).
     * @param int|null $lastStep the last accepted step — it and earlier ones are not accepted (no code twice)
     * @return int|null the accepted step or null
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null, int $window = 1): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $key = self::base32Decode($secret);
        $now = self::step($time);
        for ($s = $now - $window; $s <= $now + $window; $s++) {
            if ($lastStep !== null && $s <= $lastStep) {
                continue;
            }
            if (hash_equals(self::codeForKey($key, $s), $code)) {
                return $s;
            }
        }
        return null;
    }

    /** URI for the QR code: otpauth://totp/Issuer:account?secret=…&issuer=Issuer */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[\s=-]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) {
                return '';
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
