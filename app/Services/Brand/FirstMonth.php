<?php

namespace App\Services\Brand;

use App\Models\AccessLink;
use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\BrandBaseline;
use App\Models\BrandFinding;
use App\Models\BrandOffering;
use App\Models\BrandSession;
use App\Models\DigitalAsset;
use App\Models\Suggestion;
use App\Services\Measurement\MeasurementSetup;
use App\Services\Site\SiteSuggestionTypes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * İlk 30 gün: the setup of a new customer as one dated list. Every step has an owner (the customer, the operator, the
 * system) and a day counted from the start of the brand's first agreement, and is read from what is already recorded:
 * the contract day, the first payment, the access link, the bound accounts, the services, the start numbers, the
 * findings, the first article and the first monthly session. Nothing is kept twice and nothing is ticked by hand.
 * The list is shown while the brand is young and leaves the page by itself.
 */
final class FirstMonth
{
    public const string TZ = 'Europe/Istanbul';

    public const array OWNERS = ['customer' => 'Müşteri', 'operator' => 'Sen', 'system' => 'Sistem'];

    /** The list stays on the brand page this long after the start, so a late step is still seen. */
    public const int SHOW_DAYS = 45;

    /** key => [label, owner, day] */
    public const array STEPS = [
        'contract' => ['Sözleşme onayı', 'customer', 2],
        'payment' => ['İlk ödeme', 'customer', 5],
        'access' => ['Erişimler', 'customer', 5],
        'site' => ['Web sitesinin bağlanması', 'operator', 7],
        'services' => ['Hizmetlerin girilmesi', 'operator', 7],
        'accounts' => ['Google hesaplarının bağlanması', 'operator', 7],
        'baseline' => ['Başlangıç sayıları', 'system', 10],
        'findings' => ['İlk bakış ve bulgular', 'system', 10],
        'article' => ['İlk yazı', 'system', 14],
        'session' => ['İlk aylık oturum ve rapor', 'system', 30],
    ];

    public function __construct(private readonly MeasurementSetup $measurement) {}

    /**
     * @return array{start: CarbonImmutable, day: int, steps: list<array{key: string, label: string, owner: string, owner_label: string, due: CarbonImmutable, done: bool, late: bool, note: string}>, done: int, total: int, late: int, next: ?array<string, mixed>}|null
     */
    public function of(Brand $brand, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $first = Agreement::query()->where('brand_id', $brand->id)->whereNotIn('kind', ['one_time', 'yearly'])->orderBy('starts_on')->orderBy('id')->first();
        if ($first === null) {
            return null;
        }
        $start = CarbonImmutable::parse(($first->starts_on ?? $first->created_at)->toDateString(), self::TZ)->startOfDay();
        $day = (int) $start->diffInDays($now->startOfDay(), false);
        if ($day < 0 || $day > self::SHOW_DAYS) {
            return null;
        }

        $paid = AgreementPayment::query()->where('agreement_id', $first->id)->whereNotNull('paid_on')->exists();
        $link = AccessLink::query()->where('brand_id', $brand->id)->orderByDesc('id')->first();
        $asked = $link !== null ? count((array) $link->asked) : 0;
        $given = $link !== null ? count(array_intersect((array) $link->asked, array_keys((array) $link->done))) : 0;
        $site = DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')->exists();
        $services = BrandOffering::query()->where('brand_id', $brand->id)->where('status', 'active')->count();
        $bound = array_filter($this->measurement->bindings($brand), fn ($value): bool => $value !== null);
        $findings = BrandFinding::query()->where('brand_id', $brand->id)->count();
        $article = Suggestion::query()->where('brand_id', $brand->id)->where('action_type', SiteSuggestionTypes::CONTENT)->where('status', Suggestion::APPLIED)->exists();
        $session = BrandSession::query()->where('brand_id', $brand->id)->orderBy('id')->first();

        $state = [
            'contract' => [$first->contract_on !== null, $first->contract_on !== null ? '' : 'Onay bekleniyor'],
            'payment' => [$paid, $paid ? '' : $first->feeLabel().' bekleniyor'],
            'access' => [$asked > 0 && $given >= $asked, $link === null ? 'Erişim bağlantısı hazırlanmadı' : $asked.' erişimden '.$given.' tanesi verildi'],
            'site' => [$site, $site ? '' : 'Marka sayfasından site eklenir'],
            'services' => [$services > 0, $services > 0 ? $services.' hizmet' : 'Hizmet girilmeden yazı ve bulgu çıkmaz'],
            'accounts' => [count($bound) >= 2, count($bound).' hesap bağlı (Analytics, Search Console, Google Ads)'],
            'baseline' => [BrandBaseline::query()->where('brand_id', $brand->id)->exists(), 'Erişimler gelince alınır'],
            'findings' => [$findings > 0, $findings > 0 ? $findings.' satır' : 'Başlangıç sayılarından sonra yazılır'],
            'article' => [$article, 'Hizmetler girilince sıraya girer'],
            'session' => [$session !== null && $session->status === 'approved', $session !== null ? 'Oturum yazıldı, onayını bekliyor' : 'Ayın sonunda yazılır'],
        ];

        $steps = [];
        foreach (self::STEPS as $key => [$label, $owner, $offset]) {
            [$done, $note] = $state[$key];
            // A written session waits for the operator, whoever wrote it.
            $who = $key === 'session' && $session !== null && ! $done ? 'operator' : $owner;
            $due = $start->addDays($offset);
            $steps[] = ['key' => $key, 'label' => $label, 'owner' => $who, 'owner_label' => self::OWNERS[$who], 'due' => $due, 'done' => $done,
                'late' => ! $done && $now->startOfDay()->gt($due), 'note' => $done ? '' : $note];
        }
        $open = array_values(array_filter($steps, fn (array $step): bool => ! $step['done']));
        if ($open === [] && $day > 30) {
            return null;
        }

        return ['start' => $start, 'day' => $day, 'steps' => $steps, 'done' => count($steps) - count($open), 'total' => count($steps),
            'late' => count(array_filter($open, fn (array $step): bool => $step['late'])), 'next' => $open[0] ?? null];
    }

    /**
     * Young brands with a step that is late, the most late steps first.
     *
     * @return Collection<int, array{brand: Brand, late: list<array<string, mixed>>, line: string}>
     */
    public function late(?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $brandIds = Agreement::query()->whereNotNull('brand_id')->whereNotIn('kind', ['one_time', 'yearly'])
            ->where(fn ($q) => $q->where('starts_on', '>=', $now->subDays(self::SHOW_DAYS)->toDateString())
                ->orWhere(fn ($n) => $n->whereNull('starts_on')->where('created_at', '>=', $now->subDays(self::SHOW_DAYS)->utc())))
            ->pluck('brand_id')->unique();

        return Brand::query()->whereIn('id', $brandIds)->orderBy('id')->get()->map(function (Brand $brand) use ($now): ?array {
            $late = array_values(array_filter($this->of($brand, $now)['steps'] ?? [], fn (array $step): bool => $step['late']));
            if ($late === []) {
                return null;
            }
            $names = array_map(fn (array $step): string => $step['label'].' ('.mb_strtolower($step['owner_label']).')', array_slice($late, 0, 2));

            return ['brand' => $brand, 'late' => $late, 'line' => 'İlk 30 günde gecikti: '.implode(', ', $names).(count($late) > 2 ? ' ve '.(count($late) - 2).' adım daha' : '')];
        })->filter()->sortByDesc(fn (array $row): int => count($row['late']))->values();
    }
}
