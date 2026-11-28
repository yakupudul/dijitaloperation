<?php

namespace App\Services\Site;

use App\Services\SeoTasks\SeoText;

/**
 * Whether a text is about the subject a title names, by rule: the share of the title's subject words (their first
 * five letters, so Turkish suffixes do not matter) the text holds. Used where an answer could land on another idea
 * (a brief or an article of one title stored under another) and where a picture or a target page is matched to an
 * idea. Question words and filler name no subject. No AI.
 */
final class TopicFit
{
    /** Below this share of shared subject words the text is about something else. */
    public const float MIN_SHARE = 0.34;

    private const array GENERIC = ['nedir', 'neden', 'nasil', 'nelerdir', 'kac', 'hangi', 'zaman', 'sonra', 'once', 'olur', 'olan', 'yapilir', 'gerekir',
        'mudur', 'midir', 'icin', 'ile', 'bir', 'gibi', 'daha', 'veya', 'kadar', 'ilk', 'hafta', 'gun', 'rehber', 'rehberi', 'hakkinda', 'merak', 'edilenler',
        'blog', 'var', 'mi', 'mu', 'ne', 'en', 've', 'da', 'de', 'ki', 'what', 'how', 'why', 'when', 'which', 'does', 'guide', 'your', 'with', 'after', 'before',
        'the', 'and', 'for', 'are', 'can', 'you', 'that', 'this', 'from', 'have', 'they', 'about', 'there', 'much', 'many', 'long', 'will', 'should'];

    /**
     * Subject words of a text, folded, as stems.
     *
     * @param  list<string>  $ignore  folded words that name no subject here (a city, the brand, the sector)
     * @return list<string>
     */
    public static function stems(string $text, array $ignore = []): array
    {
        $words = preg_split('/[^a-z0-9]+/', SeoText::fold(str_replace(['-', '_', '/'], ' ', $text))) ?: [];
        $skip = array_flip(array_map(fn (string $w): string => mb_substr($w, 0, 5), $ignore));

        return array_values(array_unique(array_filter(array_map(fn (string $w): string => mb_substr($w, 0, 5),
            array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3 && ! is_numeric($w) && ! in_array($w, self::GENERIC, true))),
            fn (string $stem): bool => ! isset($skip[$stem]))));
    }

    /**
     * The share of the subject's words the text holds; null when it cannot be told (fewer than two subject words, an
     * empty text, or the two are in different languages).
     */
    public static function share(string $subject, string $text): ?float
    {
        $want = self::stems($subject);
        if (count($want) < 2 || trim($text) === '' || self::turkish($subject) !== self::turkish(mb_substr($text, 0, 3000))) {
            return null;
        }
        $have = array_flip(self::stems($text));

        return count(array_filter($want, fn (string $stem): bool => isset($have[$stem]))) / count($want);
    }

    /** False only when the text is clearly about another subject than the title. */
    public static function fits(string $subject, string $text): bool
    {
        $share = self::share($subject, $text);

        return $share === null || $share >= self::MIN_SHARE;
    }

    /**
     * Whether a short text (a title, a search) reads as Turkish: a letter only Turkish has (ğ, ı, ş), or two of its
     * most common small words. German or French letters (ö, ü, ç) alone do not make a text Turkish.
     */
    public static function turkish(string $text): bool
    {
        return preg_match('/[ğışĞİŞ]/u', $text) === 1
            || preg_match_all('/(?<![\p{L}])(ve|bir|için|icin|nasıl|nasil|nedir|ile|kadar|sonra|olur|neden|hangi|mi|mu|mü|mı|ne|zaman|var)(?![\p{L}])/iu', $text) >= 2;
    }

    /**
     * How a title stands to the page it would rewrite: `fits`, `differs` (same language, another subject), `other_language`
     * (it cannot be told by words) or `unknown` (too few subject words).
     */
    public static function verdict(string $subject, string $text): string
    {
        if (count(self::stems($subject)) < 2 || trim($text) === '') {
            return 'unknown';
        }
        if (self::turkish($subject) !== self::turkish(mb_substr($text, 0, 3000))) {
            return 'other_language';
        }

        return self::share($subject, $text) >= self::MIN_SHARE ? 'fits' : 'differs';
    }
}
