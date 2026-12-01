<?php

namespace App\Services\Brand;

use App\Enums\DigitalAssetStatus;
use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Services\Compliance\ForbiddenTerms;
use App\Services\Site\ContentPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Marka kuralları kapısı: the rules of a brand read in one place before a proposal reaches the operator. A finding, a
 * job of the monthly session, a line of the customer report or a content idea that breaks a rule is turned away and
 * counted, so the operator does not have to catch the contradiction by eye.
 *
 * The rules themselves stay where they are kept: the forbidden phrases in compliance_rules (sector pack, sector and
 * the brand's own), the language of the brand's sites on the site.
 */
final class BrandRules
{
    public const int DAYS = 30;

    /** @var array<int, array{forbidden: list<string>, languages: list<string>}> */
    private array $cache = [];

    /**
     * What the brand is bound by, for its page and for a writer.
     *
     * @return array{forbidden: list<string>, languages: list<string>}
     */
    public function of(Brand $brand): array
    {
        return $this->cache[$brand->id] ??= [
            'forbidden' => ForbiddenTerms::forBrand($brand)->phrases(),
            // A site's language does not change within the day; the brand page asks on every render.
            'languages' => Cache::remember('brand-rules.languages.'.$brand->id, now()->addHours(6), fn (): array => DigitalAsset::query()
                ->where('brand_id', $brand->id)->where('type', 'website')->where('status', DigitalAssetStatus::Active)->get()
                ->map(fn (DigitalAsset $site): string => ContentPlanner::mainLanguage($site))->unique()->values()->all()),
        ];
    }

    /**
     * Why this proposal may not stand, or null. Words inside quotation marks are not read: a finding that reports a
     * forbidden phrase on the site has to be able to name it.
     */
    public function breach(Brand $brand, string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $rules = $this->of($brand);
        if ($rules['languages'] !== [] && ! in_array('tr', $rules['languages'], true)
            && preg_match('/türkçe\s+(bir\s+|yeni\s+)?(sayfa|yazı|içerik|blog|makale|başlık|metin)/iu', $text) === 1) {
            return 'Bu markanın sitesi Türkçe değil ('.implode(', ', $rules['languages']).'); Türkçe içerik önerilmez.';
        }
        $unquoted = (string) preg_replace('/«[^»]*»|"[^"]*"|“[^”]*”|\'[^\']{2,}\'/u', ' ', $text);
        $hits = ForbiddenTerms::forBrand($brand)->blocking($unquoted);
        if ($hits !== []) {
            return 'Bu markanın yasak ifadesi geçiyor: «'.implode('», «', array_slice($hits, 0, 3)).'».';
        }

        return null;
    }

    /** Counts something the rules turned away. */
    public function refused(Brand $brand, string $place, string $subject, string $reason): void
    {
        DB::table('brand_rule_refusals')->insert(['brand_id' => $brand->id, 'place' => mb_substr($place, 0, 40), 'subject' => mb_substr(trim($subject), 0, 255),
            'reason' => mb_substr($reason, 0, 255), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The last 30 days of one brand.
     *
     * @return array{count: int, rows: list<array{place: string, subject: string, reason: string, at: CarbonImmutable}>}
     */
    public function refusals(Brand $brand): array
    {
        $query = DB::table('brand_rule_refusals')->where('brand_id', $brand->id)->where('created_at', '>=', now()->subDays(self::DAYS));

        return [
            'count' => (clone $query)->count(),
            'rows' => (clone $query)->orderByDesc('id')->limit(8)->get()->map(fn (object $r): array => ['place' => (string) $r->place, 'subject' => (string) $r->subject,
                'reason' => (string) $r->reason, 'at' => CarbonImmutable::parse((string) $r->created_at)])->all(),
        ];
    }
}
