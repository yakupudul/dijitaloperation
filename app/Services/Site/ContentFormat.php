<?php

namespace App\Services\Site;

use App\Services\SeoTasks\SeoText;
use Carbon\CarbonImmutable;

/**
 * Yazının biçimi ve uzunluğu konuya göre (yakup, 2026-10-15 "yazıların uzunluğu hep aynı"): the question the article
 * answers decides its shape and length, not one template. A quick question gets a short direct answer, a process its
 * steps, a comparison a table, the cluster's main page the whole subject. When the pages that do well in the cluster
 * elsewhere (benchmarks) are longer, the range follows them; the writer also looks at Google's first results itself.
 */
final class ContentFormat
{
    /** @var array<string, array{label: string, words: array{0: int, 1: int}, shape: string}> */
    public const array INTENTS = [
        'quick' => ['label' => 'Kısa soru', 'words' => [450, 750],
            'shape' => 'The first paragraph answers the question in 2–3 sentences; then the few things that change the answer, each briefly. No long background.'],
        'process' => ['label' => 'Süreç', 'words' => [900, 1400],
            'shape' => 'The steps in order as an <ol> (what happens, how long it takes, what the person feels or does), then before / after care.'],
        'comparison' => ['label' => 'Karşılaştırma', 'words' => [1100, 1800],
            'shape' => 'A <table> comparing the options on the points that decide (how it works, who it suits, duration, care), then who each option suits.'],
        'cost' => ['label' => 'Maliyet', 'words' => [900, 1300],
            'shape' => 'What the cost depends on, one heading per factor, and why two people get different plans; never a price unless DATA_JSON states it.'],
        'guide' => ['label' => 'Rehber', 'words' => [900, 1400],
            'shape' => 'Answer, then the points a person weighs when deciding, the fears or myths answered calmly, and when to see the expert.'],
        'pillar' => ['label' => 'Ana sayfa', 'words' => [1500, 2500],
            'shape' => 'The whole subject of the cluster: what it is, who it suits, the process, options, recovery and care, with a short section per sub-question that links to the site\'s own page on it.'],
    ];

    /** An article shorter than this share of the range's minimum is written again once. */
    public const float SHORT_SHARE = 0.75;

    /**
     * @param  list<array{word_count?: int}>  $benchmarks
     * @return array{intent: string, label: string, words: array{0: int, 1: int}, shape: string}
     */
    public static function for(string $title, ?string $query, string $pageType, ?string $angle, array $benchmarks = []): array
    {
        $intent = self::intent($title, $query, $pageType, $angle);
        $format = self::INTENTS[$intent];
        [$min, $max] = $format['words'];
        $counts = array_values(array_filter(array_map(fn (array $b): int => (int) ($b['word_count'] ?? 0), $benchmarks), fn (int $n): bool => $n >= 200));
        if ($counts !== []) {
            sort($counts);
            $median = $counts[intdiv(count($counts), 2)];
            // The bar follows the pages that do well, within reason: never under the shape's own minimum, at most 1.5× its maximum.
            $max = min((int) round($max * 1.5), max($max, (int) round($median * 1.1)));
            $min = min($max - 200, max($min, (int) round($median * 0.8)));
        }

        return ['intent' => $intent, 'label' => $format['label'], 'words' => [$min, $max], 'shape' => $format['shape']];
    }

    public static function intent(string $title, ?string $query, string $pageType, ?string $angle): string
    {
        if (in_array($pageType, ['hizmet', 'lokasyon'], true)) {
            return 'pillar';
        }
        // Title and search are read apart: "… yapılır mı?" + "… yapılır mı" is not an "A mı B mi" comparison.
        $texts = array_map(fn (string $t): string => ' '.SeoText::fold($t).' ', array_filter([$title, (string) $query]));
        $has = fn (string $pattern): bool => collect($texts)->contains(fn (string $text): bool => preg_match($pattern, $text) === 1);

        return match (true) {
            $angle === 'comparison' || $has('/ (fark|farki|farklari|karsilastir\w*|vs|versus|yoksa|hangisi|difference|compare\w*) /') || $has('/ m[iu]( [^ ]+){1,4} m[iu] /') => 'comparison',
            $has('/ (fiyat\w*|maliyet\w*|ucret\w*|para|price|cost\w*) /') => 'cost',
            $angle === 'process' || $has('/ (nasil yapilir|nasil uygulanir|nasil ilerler|asama\w*|adim\w*|surec\w*|how is|how are|steps?) /') => 'process',
            $angle === 'expert_answer' || $has('/ (kac gun|kac saat|kac hafta|kac ay|kac seans|ne zaman|ne yenir|yenir mi|olur mu|normal mi|gecer mi|how long|when) /') => 'quick',
            default => 'guide',
        };
    }

    /** Words of the article body (HTML). */
    public static function words(string $html): int
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** The questions heading by language (the writer's template names it in Turkish). */
    private const array FAQ_HEADINGS = ['en' => 'Frequently asked questions', 'de' => 'Häufig gestellte Fragen', 'fr' => 'Questions fréquentes', 'nl' => 'Veelgestelde vragen',
        'it' => 'Domande frequenti', 'es' => 'Preguntas frecuentes', 'ru' => 'Часто задаваемые вопросы', 'ar' => 'الأسئلة الشائعة', 'pl' => 'Najczęściej zadawane pytania',
        'sv' => 'Vanliga frågor', 'da' => 'Ofte stillede spørgsmål', 'no' => 'Ofte stilte spørsmål'];

    /** A text in another language that kept the Turkish "Sık sorulan sorular" heading gets that language's heading, by rule. */
    public static function localizeFaqHeading(string $html, string $language): string
    {
        $heading = self::FAQ_HEADINGS[strtolower(substr($language, 0, 2))] ?? null;

        return $heading === null ? $html
            : (string) preg_replace('#(<h([2-4])\b[^>]*>)\s*S[ıi]k(?:ça)?\s+sorulan\s+sorular\s*(</h\2>)#iu', '$1'.$heading.'$3', $html);
    }

    private const array UPDATED_LABELS = ['tr' => ['Son güncelleme', 'Editör'], 'en' => ['Last updated', 'Editor'], 'de' => ['Zuletzt aktualisiert', 'Redaktion'],
        'fr' => ['Dernière mise à jour', 'Rédaction'], 'nl' => ['Laatst bijgewerkt', 'Redactie'], 'es' => ['Última actualización', 'Edición'],
        'it' => ['Ultimo aggiornamento', 'Redazione'], 'ru' => ['Обновлено', 'Редактор'], 'ar' => ['آخر تحديث', 'المحرر']];

    /**
     * Son güncelleme satırı (2026-11-28): the text ends with the day it was last written and, when the brand has one,
     * its editor's contact. An earlier line is replaced, never repeated.
     */
    public static function stamp(string $html, string $language, CarbonImmutable $date, ?string $editor = null): string
    {
        $code = strtolower(substr($language, 0, 2));
        [$updated, $by] = self::UPDATED_LABELS[$code] ?? self::UPDATED_LABELS['en'];
        $html = trim((string) preg_replace('#\s*<p class="last-updated">.*?</p>#isu', '', $html));
        $day = $date->locale(isset(self::UPDATED_LABELS[$code]) ? $code : 'en')->isoFormat('D MMMM YYYY');
        $editor = trim((string) $editor);

        return $html === '' ? $html : $html."\n".'<p class="last-updated"><small>'.e($updated.': '.$day.($editor !== '' ? ' · '.$by.': '.$editor : '')).'</small></p>';
    }

    /**
     * How much of a new text is really new against the page it replaces: the share of its sentences the old text does
     * not hold (folded, sentences of four words and more). Null when either side is too short to tell.
     */
    public static function changedShare(string $newHtml, string $oldText): ?float
    {
        $sentences = fn (string $text): array => array_values(array_unique(array_filter(array_map(
            fn (string $s): string => trim((string) preg_replace('/[^a-z0-9]+/', ' ', SeoText::fold($s))),
            preg_split('/(?<=[.!?:])\s+|\R+/u', html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: []),
            fn (string $s): bool => substr_count($s, ' ') >= 3)));
        $new = $sentences($newHtml);
        $old = array_flip($sentences($oldText));
        if (count($new) < 5 || count($old) < 5) {
            return null;
        }

        return count(array_filter($new, fn (string $s): bool => ! isset($old[$s]))) / count($new);
    }

    /** Whether a text reads as Turkish: its own letters (ğ, ı, ş) are a steady share of it. */
    public static function readsTurkish(string $text): bool
    {
        $letters = preg_match_all('/\p{L}/u', $text);

        return $letters > 0 && preg_match_all('/[ğışĞİŞ]/u', $text) / $letters >= 0.03;
    }

    /**
     * Headings left with nothing under them (the next heading is the same or a higher level, or the text ends) are
     * removed: a block dropped for an invented number or phone must not leave an empty section behind (Bornova Hurda,
     * 2026-10-16: the last "teklif alın" heading of 13 articles stood empty).
     */
    public static function dropEmptySections(string $html): string
    {
        do {
            $before = $html;
            $html = (string) preg_replace_callback('#<h(?<level>[2-6])\b[^>]*>(?:(?!</?h[1-6]\b).)*</h\k<level>>\s*(?=<h(?<next>[2-6])\b|\z)#is',
                fn (array $m): string => ($m['next'] ?? '') === '' || (int) $m['next'] <= (int) $m['level'] ? '' : $m[0], $html);
        } while ($html !== $before);

        return trim($html);
    }

    /** @param  array{words: array{0: int, 1: int}}  $format */
    public static function tooShort(int $words, array $format): bool
    {
        return $words < (int) floor($format['words'][0] * self::SHORT_SHARE);
    }
}
