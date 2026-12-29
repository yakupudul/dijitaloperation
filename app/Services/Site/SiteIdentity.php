<?php

namespace App\Services\Site;

use App\Models\Brand;
use App\Models\BrandMemory;
use App\Models\ComplianceRule;
use App\Models\DigitalAsset;
use App\Services\Compliance\ComplianceRuleKinds;
use App\Services\Compliance\ForbiddenTerms;

/**
 * Site kimliği (2026-12-29): one website of a brand can speak as a firm of its own. The brand's profile, facts and pages
 * are one per brand, so every article of such a site named the brand, its branch and its promises again. What holds for
 * one website only is one `brand_memory` row (kind "site"), written in Marka › Ayarlar or by Claude (save-brand-fact with
 * site_id):
 *  - say: how this site presents itself (its name, region, what it offers), lines its writer follows;
 *  - never: names, places and promises its texts never hold. A rule, not advice: it is read like a sector rule
 *    (SectorPackRegistry::rulesForBrand), so the word is kept from the writer, corrected when written and never sent.
 * A website without the row works as before.
 */
final class SiteIdentity
{
    public const string KIND = 'site';

    /** `origin` of the rules made from the never-words; the checker matches them at the start of a word. */
    public const string ORIGIN = 'site';

    private const int MAX_LINES = 40;

    /**
     * @param  list<string>  $say
     * @param  list<string>  $never
     */
    private function __construct(public readonly array $say, public readonly array $never) {}

    public static function for(?DigitalAsset $site): self
    {
        $data = $site?->brand_id === null ? [] : (array) BrandMemory::query()->where(self::key($site))->first()?->data;

        return new self(self::lines((array) ($data['say'] ?? [])), self::lines((array) ($data['never'] ?? [])));
    }

    /**
     * The whole row is written anew; both lists empty = the site speaks for the brand again.
     *
     * @param  array<int, string>  $say
     * @param  array<int, string>  $never
     */
    public static function write(DigitalAsset $site, array $say, array $never): self
    {
        $new = new self(self::lines($say), self::lines($never));
        if ($new->isEmpty()) {
            BrandMemory::query()->where(self::key($site))->delete();
        } else {
            BrandMemory::query()->updateOrCreate(self::key($site), ['summary' => null, 'data' => ['say' => $new->say, 'never' => $new->never]]);
        }

        return $new;
    }

    /** @return list<array{site_id: int, site: string, say: list<string>, never: list<string>}> the brand's websites that have a row */
    public static function ofBrand(Brand $brand): array
    {
        return $brand->digitalAssets()->where('type', 'website')->orderBy('id')->get()
            ->map(fn (DigitalAsset $site): array => ['site_id' => (int) $site->id, 'site' => (string) ($site->domain ?: $site->name)] + get_object_vars(self::for($site)))
            ->filter(fn (array $row): bool => $row['say'] !== [] || $row['never'] !== [])->values()->all();
    }

    public function isEmpty(): bool
    {
        return $this->say === [] && $this->never === [];
    }

    /** @return list<string> the lines an AI step gets as the brand's `house_rules` */
    public function houseRules(): array
    {
        return $this->isEmpty() ? [] : ['This website speaks as a firm of its own: these lines win over what the rest of this data says about the brand.', ...$this->say];
    }

    /** @return list<ComplianceRule> one blocking rule per never-word (not stored) */
    public function rules(): array
    {
        return array_map(fn (string $word): ComplianceRule => new ComplianceRule([
            'pack_id' => 'site', 'rule_key' => 'site-words', 'kind' => ComplianceRuleKinds::FORBIDDEN, 'label' => 'Bu sitede anılmaz', 'patterns' => [$word],
            'message' => 'Bu web sitesi bu sözü hiç kullanmaz: cümleyi onsuz yeniden kur, yerine benzerini koyma.', 'severity' => 'high', 'applies_to' => null,
            'active' => true, 'origin' => self::ORIGIN,
        ]), $this->never);
    }

    /** The name the site's texts are written for: the brand's, or the site's own address when the site never says that name. */
    public static function name(Brand $brand, ?DigitalAsset $site): string
    {
        return $site === null || ForbiddenTerms::forBrand($brand, $site)->own((string) $brand->name) === []
            ? (string) $brand->name
            : (string) preg_replace('/^www\./', '', (string) parse_url(SiteScope::origin($site), PHP_URL_HOST));
    }

    /**
     * BrandMemoryService::contextFor() as this site may tell it: its own name, its own lines as the profile's
     * `house_rules`, and nothing that holds one of its never-words.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function context(array $context, Brand $brand, DigitalAsset $site): array
    {
        $terms = ForbiddenTerms::forBrand($brand, $site);
        $text = fn (mixed $value): string => is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        $clean = fn (mixed $rows): array => array_filter((array) $rows, fn (mixed $row): bool => $terms->own($text($row)) === []);
        $notes = array_map(fn (mixed $note): mixed => is_string($note) ? implode("\n", $terms->allowed(preg_split('/\R/u', $note) ?: [])) : $note, (array) $context['notes']);
        $page = fn (array $p): array => ['title' => $terms->line((string) $p['title']) ?: null, 'summary' => $terms->line((string) $p['summary']) ?: null,
            'facts' => array_values($clean($p['facts'])), 'sections' => array_values($clean($p['sections']))] + $p;
        $profile = (array) $context['profile'];

        return [
            'profile' => ['name' => self::name($brand, $site), 'house_rules' => $this->houseRules(), 'services' => array_values($clean($profile['services'] ?? [])),
                'areas' => array_values($clean($profile['areas'] ?? []))] + $profile,
            'notes' => $clean($notes),
            'pages' => array_map($page, $context['pages']), 'related_pages' => array_map($page, $context['related_pages']),
            'standards' => array_values($clean($context['standards'])),
        ] + $context;
    }

    /** @return array<string, mixed> */
    private static function key(DigitalAsset $site): array
    {
        return ['brand_id' => (int) $site->brand_id, 'kind' => self::KIND, 'ref_type' => 'website', 'ref_id' => (int) $site->id];
    }

    /**
     * @param  array<int, mixed>  $lines
     * @return list<string>
     */
    private static function lines(array $lines): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map(fn (mixed $l): string => is_string($l) ? mb_substr(trim($l), 0, 300) : '', $lines),
            fn (string $l): bool => mb_strlen($l) >= 2))), 0, self::MAX_LINES);
    }
}
