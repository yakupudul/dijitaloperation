<?php

namespace App\Support\Inbox;

use App\Services\SeoTasks\SeoText;

/**
 * Whether a customer's message asks the agency for something, and which kind of request it is: a thing that does not
 * work (problem), a thing to be done (wish), or a question. A thank-you or a greeting is none of them.
 */
final class RequestKind
{
    private const string PROBLEM = '/\b(calismiyor|acilmiyor|gorunmuyor|bozuk|bozuldu|hata veriyor|hata var|sorun var|yanlis (yaziyor|gorunuyor|cikiyor)|kapanmis|dustu|gelmiyor)\b/u';

    private const string WISH = '/\b(\p{L}+ (misiniz|misin)|\p{L}+ebilir misiniz|\p{L}+abilir misiniz|rica (ediyorum|ederim|etsem)|lutfen|ekleyelim|degistirelim|kaldiralim|guncelleyelim|ekleyin|degistirin|kaldirin|guncelleyin|istiyoruz|istiyorum|gerekiyor|lazim)\b/u';

    /** @return 'problem'|'wish'|'question'|null */
    public static function of(string $text): ?string
    {
        $folded = SeoText::fold($text);
        if (mb_strlen($folded) < 12) {
            return null;
        }

        return match (true) {
            preg_match(self::PROBLEM, $folded) === 1 => 'problem',
            preg_match(self::WISH, $folded) === 1 => 'wish',
            str_contains($text, '?') => 'question',
            default => null,
        };
    }
}
