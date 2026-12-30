<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\security;

/**
 * Small TOTP implementation (RFC 6238, SHA1, 30 second steps, 6 digits).
 */
final class Totp{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20) : string{
        $raw = random_bytes($bytes);
        $bits = '';
        foreach(str_split($raw) as $char){
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $secret = '';
        foreach(str_split($bits, 5) as $chunk){
            $secret .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $secret;
    }

    public static function base32Decode(string $secret) : string{
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $bits = '';
        $length = strlen($secret);
        for($i = 0; $i < $length; $i++){
            $value = strpos(self::ALPHABET, $secret[$i]);
            if($value === false){
                continue;
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $output = '';
        foreach(str_split($bits, 8) as $byte){
            if(strlen($byte) === 8){
                $output .= chr(bindec($byte));
            }
        }
        return $output;
    }

    public static function code(string $secret, int $counter) : string{
        $key = self::base32Decode($secret);
        if($key === ''){
            return '';
        }
        $binary = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binary, $key, true);
        if(strlen($hash) < 20){
            return '';
        }
        $offset = ord($hash[19]) & 0x0F;
        $value = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        ) % 1000000;
        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $code, int $window = 1) : bool{
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if(!preg_match('/^\d{6}$/', $code)){
            return false;
        }
        $counter = intdiv(time(), 30);
        for($i = -$window; $i <= $window; $i++){
            $expected = self::code($secret, $counter + $i);
            if($expected !== '' && hash_equals($expected, $code)){
                return true;
            }
        }
        return false;
    }
}
