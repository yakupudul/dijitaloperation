<?php

namespace App\Support\Sales;

/**
 * A password written into a chat is not shown in the open on the card: its value is covered until asked for.
 * Nothing stored is changed.
 */
final class SecretMask
{
    private const string LABELS = 'şifresi|sifresi|şifre|sifre|parolası|parolasi|parola|password|passwd|pass|pwd|pw';

    /** @return array{text: string, masked: bool} */
    public static function mask(string $text): array
    {
        $count = 0;
        $out = preg_replace_callback('/\b('.self::LABELS.')(\s*[:=]\s*|\s+)(\S{4,})/iu', function (array $m): string {
            // "şifre gönderir misiniz" is a sentence; a value has a digit or a sign in it, or follows ":" / "=".
            $strict = preg_match('/[:=]/', $m[2]) === 1;
            if (! $strict && preg_match('/^(?=.*\d)(?=.*\p{L})|[^\p{L}\p{N}]/u', $m[3]) !== 1) {
                return $m[0];
            }

            return $m[1].$m[2].'••••••';
        }, $text, -1, $count);
        $out = (string) $out;

        return ['text' => $out, 'masked' => $out !== $text];
    }
}
