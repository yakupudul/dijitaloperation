<?php

namespace App\Support;

/** The ending a number takes in Turkish when it is read aloud: "%50'si", "%33'ü", "%10'u", "%6'sı". */
final class TurkishSuffix
{
    private const array UNITS = [1 => 'i', 2 => 'si', 3 => 'ü', 4 => 'ü', 5 => 'i', 6 => 'sı', 7 => 'si', 8 => 'i', 9 => 'u'];

    private const array TENS = [1 => 'u', 2 => 'si', 3 => 'u', 4 => 'ı', 5 => 'si', 6 => 'ı', 7 => 'i', 8 => 'i', 9 => 'ı'];

    /** The possessive ending of a number as written ("12", "12,5", "1.250"): the last digit that is read decides. */
    public static function of(int|float|string $number): string
    {
        $digits = (string) preg_replace('/\D/', '', is_string($number) ? $number : (string) (int) round($number));
        if ($digits === '' || (int) $digits === 0) {
            return 'ı';
        }
        $unit = (int) substr($digits, -1);
        if ($unit !== 0) {
            return self::UNITS[$unit];
        }
        $tens = (int) substr($digits, -2, 1);
        if ($tens !== 0) {
            return self::TENS[$tens];
        }
        $zeros = strlen($digits) - strlen(rtrim($digits, '0'));

        // yüz → 'ü, bin → 'i, milyon → 'u
        return $zeros >= 6 ? 'u' : ($zeros >= 3 ? 'i' : 'ü');
    }

    /** "50" → "50'si". */
    public static function with(int|float|string $number): string
    {
        return $number."'".self::of($number);
    }
}
