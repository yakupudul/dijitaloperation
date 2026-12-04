<?php

namespace App\Services\Site;

use App\Models\Brand;
use App\Models\BrandClusterPage;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\Page;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\Brand\BrandAudit;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\ExternalWrites\WordPressDraftWriter;
use App\Services\Queries\ClusterEditor;
use App\Services\SeoTasks\SeoText;
use App\Services\Site\Analysis\SitePagesReader;
use App\Support\Options\LocationOptions;
use App\Support\SchemaState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Bir küme sitede birden fazla sayfayla eşleşirse: the main page of the cluster row plus the other pages that answer
 * the same need — the AI match's `also_page_ids` (content) and the pages Google shows with ≥ CONFLICT of the cluster's
 * Search Console impressions. Every overlapping page becomes one suggestion in the work list (`site.cluster_overlap`)
 * with a rule recommendation:
 * - redirect ("301 ile birleştir"): the page is about the same thing (sameNeed: its address adds no subject word of its
 *   own), gets little of the cluster's traffic, is no other cluster's target and is not a service page while the main
 *   page is a blog / Q&A page — its content goes into the main page, the URL
 *   redirects there through the site's SEO plugin and the page becomes a draft (connector 1.9.0, undoable);
 * - differentiate ("Ayrıştır"): the page gets real traffic, is the target of another cluster or is a location page —
 *   it is kept and focused on its own need, with a link to the main page;
 * - review ("Ana sayfayı gözden geçir"): the page gets most of the cluster's impressions, or it is a service page and
 *   the main page is not — the main page choice is the mistake, never a 301 ("Ana sayfa bu olsun").
 * A page is proposed for a 301 in one cluster only (to one main page). The site's home page, language home pages,
 * contact / about / legal pages, pages in another language (field or /en/ path prefix) and pages tied only to other
 * services are never an overlap. Overlaps that are gone close their suggestion. Operator-added pages
 * (extra_page_ids) are never an overlap. The same cluster · main page · page pair is one suggestion whichever
 * language row found it.
 */
final class ClusterOverlaps
{
    public const string DECISION = 'site.cluster_overlap';

    public const string TYPE = 'cluster_overlap';

    public const string REDIRECT = 'redirect';

    public const string DIFFERENTIATE = 'differentiate';

    public const string REVIEW = 'review';

    /** Note of an overlap the system closed because it was gone; it reopens when the overlap comes back. */
    public const string GONE = 'Çakışma kalktı.';

    /** Note of an overlap Claude's check (OverlapCheck) closed as a wrong pairing. */
    public const string CHECK_CLOSED = 'Claude kontrol etti: yanlış eşleşme.';

    /** Page categories that sell a service: never redirected into a blog / Q&A page. */
    private const array MONEY = ['hizmet', 'lokasyon'];

    public function __construct(
        private readonly ExternalWriteService $writes,
        private readonly BrandMemoryService $memory,
        private readonly ClusterPageShares $shares,
    ) {}

    /**
     * @param  array<int, list<array{url: string, url_key: string, impressions: int, share: float}>>  $shares  cluster id → Search Console pages
     * @return int open overlaps (decided ones not counted)
     */
    public function sync(DigitalAsset $site, Brand $brand, array $shares = []): int
    {
        // Language-less rows first: a pair several rows find keeps the language row (the website tab lists it there).
        $rows = BrandClusterPage::query()->with('cluster')->where('brand_id', $brand->id)->where('website_asset_id', $site->id)
            ->where('excluded', false)->whereNotNull('page_id')->orderBy('id')->get()->filter(fn (BrandClusterPage $row): bool => $row->cluster !== null)
            ->sortBy(fn (BrandClusterPage $row): array => [filled($row->language) ? 1 : 0, (int) $row->id])->values();
        $rowIds = $rows->groupBy('cluster_id')->map(fn ($group): array => $group->pluck('id')->map(fn ($id): int => (int) $id)->all())->all();
        $pages = Page::query()->where('website_asset_id', $site->id)->get(['id', 'url', 'path', 'language', 'category', 'title', 'h1', 'wp_post_id'])->keyBy('id');
        $checks = self::checks($brand);
        $byKey = $pages->mapWithKeys(fn (Page $p): array => [SeoText::urlKey((string) $p->url) => (int) $p->id])->all();
        $targets = BrandClusterPage::query()->where('website_asset_id', $site->id)->where('excluded', false)->whereNotNull('page_id')
            ->get(['cluster_id', 'page_id'])->groupBy('page_id')->map(fn ($group): array => $group->pluck('cluster_id')->map(fn ($id): int => (int) $id)->all())->all();
        $pageServices = BrandAudit::pageServices($site);
        $primary = SiteScope::primaryLanguage($site);
        $hubs = self::hubPaths($pages->map(fn (Page $p): string => self::path($p))->all());
        $found = [];
        foreach ($rows as $row) {
            $main = $pages->get((int) $row->page_id);
            if ($main === null || ! self::mainLanguage($primary, (string) $row->language, $main)) {
                continue;
            }
            $gsc = [];
            foreach ($shares[(int) $row->cluster_id] ?? [] as $share) {
                if (isset($byKey[$share['url_key']])) {
                    $gsc[$byKey[$share['url_key']]] = (float) $share['share'];
                }
            }
            $overlaps = (array) $row->overlap_page_ids;
            foreach ($gsc as $pageId => $share) {
                if ($share >= ClusterPageShares::CONFLICT) {
                    $overlaps[] = $pageId;
                }
            }
            $skip = [(int) $row->page_id, ...array_map('intval', (array) $row->extra_page_ids)];
            foreach (array_unique(array_map('intval', $overlaps)) as $pageId) {
                $page = $pages->get($pageId);
                if ($page === null || in_array($pageId, $skip, true) || ! self::sameLanguage((string) ($row->language ?: $main->language), $main, $page)
                    || self::never($page) || self::otherService($pageServices[$pageId] ?? [], (int) $row->cluster->service_id)) {
                    continue;
                }
                $share = $gsc[$pageId] ?? 0.0;
                $otherTarget = array_diff($targets[$pageId] ?? [], [(int) $row->cluster_id]) !== [];
                $hub = isset($hubs[self::hubKey(self::path($page))]);
                [$recommendation, $basis] = self::checked(self::recommend($main, $page, $share, $gsc[(int) $main->id] ?? 0.0, $otherTarget, $hub), $checks[self::pairKey((int) $main->id, $pageId)] ?? null);
                $found[] = ['row' => $row, 'main' => $main, 'page' => $page, 'share' => $share, 'recommendation' => $recommendation, 'basis' => $basis];
            }
        }
        $kept = [];
        foreach (self::oneRedirectPerPage($found) as $item) {
            $suggestion = $this->upsert($site, $brand, $item, $rowIds[(int) $item['row']->cluster_id] ?? [(int) $item['row']->id]);
            $kept[(int) $suggestion->id] = in_array($suggestion->status, [Suggestion::OPEN, Suggestion::RECHECK], true);
        }
        Suggestion::query()->where('brand_id', $brand->id)->where('decision_key', self::DECISION)
            ->whereIn('status', [Suggestion::OPEN, Suggestion::RECHECK, Suggestion::SNOOZED])->whereNotIn('id', array_keys($kept) ?: [0])->get()
            ->filter(fn (Suggestion $s): bool => (int) data_get($s->action, 'site_id') === (int) $site->id)
            ->each(fn (Suggestion $s) => $s->forceFill(['status' => Suggestion::APPLIED, 'resolved_at' => now(), 'operator_note' => self::GONE])->save());

        return count(array_filter($kept));
    }

    /** sync() with the Search Console shares of every cluster of the site (after an operator change). */
    public function refresh(DigitalAsset $site, Brand $brand): int
    {
        $clusterIds = BrandClusterPage::query()->where('brand_id', $brand->id)->where('website_asset_id', $site->id)
            ->distinct()->pluck('cluster_id')->map(fn ($id): int => (int) $id)->all();

        return $this->sync($site, $brand, $this->shares->forClusters($brand, $site, $clusterIds));
    }

    /** "301 ile birleştir" on one overlap. */
    public function redirect(Suggestion $suggestion, User $user): void
    {
        $this->redirectMany(collect([$suggestion]), $user);
    }

    /**
     * "301 ile birleştir" on one or many overlaps: per site one approved write (≤ 100 changes). The connector (≥ 1.9.0)
     * writes each redirect into the site's SEO plugin (Rank Math, Yoast Premium or Redirection; its own redirect
     * list only where none can) and turns the redirected page into a draft — never deleted, undoable. The suggestion
     * waits as "Siteye yazılıyor" and becomes applied only when the site confirms (writeFinished).
     *
     * @param  Collection<int, Suggestion>  $suggestions
     * @return int pages sent
     */
    public function redirectMany(Collection $suggestions, User $user): int
    {
        $errors = [];
        $bySite = [];
        foreach ($suggestions as $suggestion) {
            try {
                [$site, $changes] = $this->mergeChange($suggestion);
                $bySite[(int) $site->id]['site'] = $site;
                $bySite[(int) $site->id]['items'][] = [$suggestion, $changes];
            } catch (ValidationException $exception) {
                $errors[] = (string) collect($exception->errors())->flatten()->first();
            }
        }
        if ($bySite === []) {
            throw ValidationException::withMessages(['write' => $errors[0] ?? 'Birleştirilecek 301 önerisi yok.']);
        }
        $sent = 0;
        foreach ($bySite as ['site' => $site, 'items' => $items]) {
            $this->assertMergeConnector($site);
            // A page and its language versions travel together; one write holds at most 100 changes.
            foreach (array_chunk($items, 20) as $chunk) {
                $before = [];
                foreach ($chunk as [$suggestion]) {
                    $before[(int) $suggestion->id] = [$suggestion->status, (array) $suggestion->action];
                    // Approved first: a sync queue runs the write (and writeFinished) inside requestSiteFixes.
                    $suggestion->forceFill(['status' => Suggestion::APPROVED, 'resolved_by' => $user->id,
                        'action' => array_merge((array) $suggestion->action, ['merge_sent_at' => now()->toIso8601String(), 'merge_error' => null])])->save();
                }
                try {
                    $this->writes->requestSiteFixes($user, $site, array_values(array_merge(...array_map(fn (array $item): array => $item[1], $chunk))), count($chunk) === 1 ? $chunk[0][0] : null);
                } catch (Throwable $exception) {
                    foreach ($chunk as [$suggestion]) {
                        [$status, $action] = $before[(int) $suggestion->id];
                        $suggestion->forceFill(['status' => $status, 'action' => $action])->save();
                    }
                    throw $exception;
                }
                foreach ($chunk as [$suggestion]) {
                    $this->memory->recordDecision($suggestion, 'onaylandı', '301 ile birleştir');
                }
                $sent += count($chunk);
            }
        }

        return $sent;
    }

    /**
     * A site write finished: every "301 ile birleştir" in it becomes applied (the site confirmed) or open again with
     * the site's error, so a merge never looks done while nothing changed on the site.
     */
    public function writeFinished(ExternalWriteAction $write): void
    {
        if ($write->action !== ExternalWriteAction::ACTION_SITE_FIX) {
            return;
        }
        $results = collect((array) data_get($write->result, 'changes', []))->keyBy('reference');
        foreach ((array) data_get($write->request_payload, 'changes', []) as $change) {
            if (($change['type'] ?? null) !== 'merge_redirect' || preg_match('/^suggestion-(\d+)-merge$/', (string) ($change['reference'] ?? ''), $match) !== 1) {
                continue;
            }
            $suggestion = Suggestion::query()->where('decision_key', self::DECISION)->find((int) $match[1]);
            if ($suggestion === null || $suggestion->status !== Suggestion::APPROVED) {
                continue;
            }
            $result = (array) $results->get($change['reference'], []);
            $action = array_merge((array) $suggestion->action, ['writes' => array_values(array_unique([...(array) (data_get($suggestion->action, 'writes') ?? []), (int) $write->id])),
                'merge_sent_at' => null]);
            if ((bool) ($result['ok'] ?? false)) {
                $suggestion->forceFill(['status' => Suggestion::APPLIED, 'applied_at' => now(), 'resolved_at' => now(),
                    'action' => array_merge($action, ['merge_error' => null, 'merge_provider' => $result['provider'] ?? null])])->save();

                continue;
            }
            $error = (string) ($result['error'] ?? $write->error ?? 'site yanıt vermedi');
            if (str_contains($error, 'redirect chain')) {
                // Connector 1.24.0 (audit S1): a 301 to a page that itself redirects would make a chain.
                $error = 'Hedef sayfa sitede zaten başka bir adrese yönleniyor; zincir 301 yapılmaz. Hedefi son adres olarak seçip yeniden onayla.';
            } elseif (str_contains($error, 'no SEO plugin can hold redirects')) {
                $error = 'Sitedeki MoxDOP eklentisi eski; 1.12.0 ve sonrası 301\'i kendi listesine yazar. Web siteleri › eklentiyi güncelle, sonra yeniden onayla.';
            }
            $suggestion->forceFill(['status' => Suggestion::OPEN, 'resolved_at' => null, 'action' => array_merge($action, ['merge_error' => mb_substr($error, 0, 300)])])->save();
        }
    }

    /** A merge write undone on the site: its overlaps are open work again. */
    public function writeUndone(ExternalWriteAction $write): void
    {
        if ($write->action !== ExternalWriteAction::ACTION_SITE_FIX || $write->status !== 'undone') {
            return;
        }
        foreach ((array) data_get($write->request_payload, 'changes', []) as $change) {
            if (($change['type'] ?? null) === 'merge_redirect' && preg_match('/^suggestion-(\d+)-merge$/', (string) ($change['reference'] ?? ''), $match) === 1) {
                Suggestion::query()->where('decision_key', self::DECISION)->whereKey((int) $match[1])->where('status', Suggestion::APPLIED)->first()
                    ?->forceFill(['status' => Suggestion::OPEN, 'applied_at' => null, 'resolved_at' => null, 'operator_note' => '301 geri alındı.'])->save();
            }
        }
    }

    /** "Ana sayfa bu olsun": the overlapping page becomes the cluster's main page (locked, like a manual URL choice). */
    public function makeMain(Suggestion $suggestion, User $user): void
    {
        if ($suggestion->decision_key !== self::DECISION || ! in_array($suggestion->status, [Suggestion::OPEN, Suggestion::RECHECK, Suggestion::SNOOZED], true)) {
            throw ValidationException::withMessages(['write' => 'Bu öneri zaten sonuçlandı.']);
        }
        $row = BrandClusterPage::query()->find((int) data_get($suggestion->action, 'row_id'));
        $page = Page::query()->find($suggestion->page_id);
        $brand = Brand::query()->find($suggestion->brand_id);
        if ($row === null || $page === null || $brand === null || (int) $row->website_asset_id !== (int) $page->website_asset_id) {
            throw ValidationException::withMessages(['write' => 'Küme ya da sayfa artık sitede yok.']);
        }
        app(ClusterEditor::class)->brandRow($row, ['page_id' => (int) $page->id]);
        $suggestion->forceFill(['status' => Suggestion::APPLIED, 'applied_at' => now(), 'resolved_by' => $user->id, 'resolved_at' => now(),
            'operator_note' => 'Kümenin ana sayfası bu sayfa yapıldı.'])->save();
        $this->memory->recordDecision($suggestion, 'onaylandı', 'Ana sayfa bu olsun');
        $site = $page->website;
        if ($site !== null) {
            $this->refresh($site, $brand);
        }
    }

    /** "Ayrı kalsın" / "Gerek yok": the operator keeps both pages; the overlap is not proposed again until it changes. */
    public function keep(Suggestion $suggestion, User $user, string $reason = ''): void
    {
        $reason = trim($reason);
        $suggestion->forceFill(['status' => Suggestion::DISMISSED, 'resolved_by' => $user->id, 'resolved_at' => now(),
            'operator_note' => mb_substr($reason === '' ? 'Ayrı kalsın.' : 'Ayrı kalsın: '.$reason, 0, 1000)])->save();
        $this->memory->recordDecision($suggestion, 'reddedildi', $reason === '' ? 'Ayrı kalsın' : 'Ayrı kalsın: '.$reason);
    }

    /** A merge sent to the site and not answered yet. */
    public static function mergePending(Suggestion $suggestion): bool
    {
        return $suggestion->status === Suggestion::APPROVED && filled(data_get($suggestion->action, 'merge_sent_at'));
    }

    /** "301 ile birleştir" can be pressed: a 301 recommendation that is open, or approved earlier and never sent. */
    public static function mergeable(Suggestion $suggestion): bool
    {
        return data_get($suggestion->action, 'recommendation') === self::REDIRECT && ! self::mergePending($suggestion)
            && in_array($suggestion->status, [Suggestion::OPEN, Suggestion::RECHECK, Suggestion::SNOOZED, Suggestion::APPROVED], true);
    }

    /**
     * The short reason shown under the overlapping page (Genel işler): the stored plain sentence, else one from the action.
     *
     * @param  array<string, mixed>  $action
     */
    public static function why(array $action): string
    {
        return self::sentence($action, 'Bu sayfa', 'ana sayfa');
    }

    /**
     * Row heading in plain words (yakup, 2026-10-19): what is wrong, named by the cluster's need.
     *
     * @param  array<string, mixed>  $action
     */
    public static function heading(array $action, string $topic): string
    {
        $topic = trim((string) preg_replace('/\s*\((hizmet|blog|soru|lokasyon|bilgi)[^)]*\)\s*$/iu', '', $topic));

        return match ($action['recommendation'] ?? null) {
            self::REDIRECT => 'İki sayfa aynı konuyu anlatıyor',
            self::REVIEW => 'Bu konuda ana sayfa yanlış seçilmiş',
            default => 'İki sayfa birbirine benziyor',
        }.($topic !== '' ? ': '.$topic : '');
    }

    /**
     * What is going on and what the system proposes, for someone who never heard of clusters or 301s.
     *
     * @param  array<string, mixed>  $action
     */
    public static function sentence(array $action, string $page, string $main): string
    {
        $percent = (int) round((float) ($action['share'] ?? 0) * 100);
        $p = '«'.$page.'»';
        $m = '«'.$main.'»';
        $link = ' ve '.$m.' sayfasına bağlantı versin.';

        return match (true) {
            ($action['recommendation'] ?? null) === self::REDIRECT => $p.' sayfası '.$m.' sayfasıyla aynı konuyu anlatıyor ve Google\'dan az ilgi görüyor'
                .(($action['basis'] ?? null) === 'checked_same' ? ' (Claude iki sayfayı okudu, aynı soruya cevap veriyorlar)' : '')
                .'. Öneri: bu sayfanın ziyaretçilerini '.$m.' sayfasına yönlendirelim. Sayfa silinmez, taslağa alınır; istersen geri alınır.',
            ($action['recommendation'] ?? null) === self::REVIEW && ($action['basis'] ?? null) === 'service' => $p.' bir hizmet sayfası, '.$m.' ise yazı ya da soru-cevap sayfası. Öneri: bu konunun ana sayfası hizmet sayfası olsun. Yönlendirme yapılmaz.',
            ($action['recommendation'] ?? null) === self::REVIEW => 'Google bu konuda en çok '.$p.' sayfasını gösteriyor (gösterimlerin %'.$percent.'\'i), ama ana sayfa '.$m.' seçilmiş. Öneri: ana sayfa '.$p.' olsun. Yönlendirme yapılmaz.',
            ($action['basis'] ?? null) === 'checked_different' => 'Claude iki sayfayı okudu: '.$p.' aynı konunun başka bir sorusunu cevaplıyor, birleştirilmez. Öneri: ikisi de kalsın, bu sayfa kendi sorusuna odaklansın'.$link,
            ($action['basis'] ?? null) === 'location' => $p.' kendi bölgesini anlatan bir sayfa, birleştirilmez. Öneri: bölgesine odaklansın'.$link,
            ($action['basis'] ?? null) === 'distinct' => $p.' aynı konunun başka bir sorusunu cevaplıyor. Öneri: ikisi de kalsın, bu sayfa kendi sorusuna odaklansın'.$link,
            ($action['basis'] ?? null) === 'parent' => $p.' bir hizmet dalının üst sayfası (altında başka sayfalar var), alt sayfasına ya da başka bir sayfaya birleştirilmez. Öneri: dalın genel sayfası olarak kalsın'.$link,
            ($action['basis'] ?? null) === 'other_target' => $p.' başka bir konunun ana sayfası, birleştirilmez. Öneri: kendi konusuna odaklansın'.$link,
            default => $p.' bu konuda kendi ziyaretçisini alıyor (gösterimlerin %'.$percent.'\'i), birleştirilmez. Öneri: metni kendi sorusuna odaklansın'.$link,
        };
    }

    /** "Kanal Tedavisi | Marka" → "Kanal Tedavisi"; the page's H1 first, its address last. */
    public static function pageName(?Page $page): string
    {
        if ($page === null) {
            return 'sayfa';
        }
        $name = trim((string) ($page->h1 ?: preg_replace('/\s+[|–—-]\s+[^|–—-]+$/u', '', (string) $page->title)));

        return $name !== '' ? mb_strimwidth($name, 0, 80, '…') : self::path($page);
    }

    /** One overlap pair: main page ↔ overlapping page. */
    public static function pairKey(int $mainId, int $pageId): string
    {
        return $mainId.'-'.$pageId;
    }

    /**
     * Claude's check of each pair of the brand (OverlapCheck): pair → verdict, only the verdicts that change a proposal.
     *
     * @return array<string, string>
     */
    private static function checks(Brand $brand): array
    {
        return Suggestion::query()->where('brand_id', $brand->id)->where('decision_key', self::DECISION)->whereNotNull('action->'.OverlapCheck::KEY)->get(['id', 'action'])
            ->mapWithKeys(fn (Suggestion $s): array => in_array(data_get($s->action, OverlapCheck::KEY.'.verdict'), ['same', 'different'], true)
                ? [(string) data_get($s->action, OverlapCheck::KEY.'.pair') => (string) data_get($s->action, OverlapCheck::KEY.'.verdict')] : [])->all();
    }

    /**
     * The rule's proposal after Claude read both pages: a 301 between pages answering different questions becomes
     * "Metni ayır"; an "Ayrıştır" that only the address rule kept apart (basis distinct) becomes a 301 when Claude
     * found both answer the same question. Traffic, another cluster's target, location and service rules stand.
     *
     * @param  array{0: string, 1: string}  $proposal
     * @return array{0: string, 1: string}
     */
    private static function checked(array $proposal, ?string $verdict): array
    {
        return match (true) {
            $verdict === 'different' && $proposal[0] === self::REDIRECT => [self::DIFFERENTIATE, 'checked_different'],
            $verdict === 'same' && $proposal === [self::DIFFERENTIATE, 'distinct'] => [self::REDIRECT, 'checked_same'],
            default => $proposal,
        };
    }

    /**
     * @return array{0: DigitalAsset, 1: list<array<string, mixed>>} the site and the connector changes of one merge (the page, then its language versions)
     */
    private function mergeChange(Suggestion $suggestion): array
    {
        $action = (array) $suggestion->action;
        if ($suggestion->decision_key !== self::DECISION || ($action['recommendation'] ?? null) !== self::REDIRECT) {
            throw ValidationException::withMessages(['write' => 'Bu çakışma için yönlendirme önerilmiyor.']);
        }
        if (! self::mergeable($suggestion)) {
            throw ValidationException::withMessages(['write' => self::mergePending($suggestion) ? 'Bu 301 zaten siteye gönderildi.' : 'Bu öneri zaten sonuçlandı.']);
        }
        $page = Page::query()->find($suggestion->page_id);
        $site = $page?->website;
        $main = Page::query()->find((int) ($action['main_page_id'] ?? 0));
        if ($page === null || $site === null || $main === null || (int) $main->website_asset_id !== (int) $site->id) {
            throw ValidationException::withMessages(['write' => 'Sayfalar artık sitede yok.']);
        }
        // A branch page (a page other pages sit under, e.g. /tedaviler/endodonti/) is never merged (yakup, 2026-12-04).
        if (self::isHub($page)) {
            throw ValidationException::withMessages(['write' => self::path($page).' bir hizmet dalının üst sayfası; altındaki sayfaya ya da başka bir sayfaya 301 ile birleştirilmez.']);
        }
        // A redirect to a page that itself redirects elsewhere would be a chain.
        $mainRedirected = Suggestion::query()->where('decision_key', self::DECISION)->where('page_id', $main->id)
            ->where(fn ($q) => $q->where('status', Suggestion::APPROVED)->orWhere(fn ($a) => $a->where('status', Suggestion::APPLIED)->whereNotNull('applied_at')))
            ->get()->contains(fn (Suggestion $s): bool => data_get($s->action, 'recommendation') === self::REDIRECT && (self::mergePending($s) || $s->status === Suggestion::APPLIED));
        if ($mainRedirected) {
            throw ValidationException::withMessages(['write' => self::path($main).' de başka bir sayfaya yönlendirildi; zincir 301 yapılmaz.']);
        }

        return [$site, [[
            'type' => 'merge_redirect', 'object_id' => (int) ($page->wp_post_id ?? 0), 'from' => self::path($page), 'value' => (string) $main->url,
            'reference' => 'suggestion-'.$suggestion->id.'-merge',
        ], ...self::translationChanges($site, $page, $main, (int) $suggestion->id)]];
    }

    /**
     * The same 301 for each language version (yakup, 2026-10-19 "çeviriler kendiliğinden gelsin"): overlaps are found
     * in the main language only, so the page's Polylang translation goes to the main page's translation in the same
     * language. A language where either version is missing, or both are the same page, gets nothing.
     *
     * @return list<array<string, mixed>>
     */
    public static function translationChanges(DigitalAsset $site, Page $page, Page $main, int $suggestionId): array
    {
        $from = self::translations($site, (int) $page->wp_post_id);
        $to = self::translations($site, (int) $main->wp_post_id);
        $changes = [];
        foreach ($from as $language => $postId) {
            $target = (int) ($to[$language] ?? 0);
            if ($postId === (int) $page->wp_post_id || $target <= 0 || $target === $postId) {
                continue;
            }
            $translated = Page::query()->where('website_asset_id', $site->id)->where('wp_post_id', $postId)->first(['id', 'url', 'path', 'wp_post_id']);
            $targetPage = Page::query()->where('website_asset_id', $site->id)->where('wp_post_id', $target)->first(['id', 'url', 'path']);
            if ($translated === null || $targetPage === null || self::never($translated)) {
                continue;
            }
            $changes[] = ['type' => 'merge_redirect', 'object_id' => $postId, 'from' => self::path($translated), 'value' => (string) $targetPage->url,
                'reference' => 'suggestion-'.$suggestionId.'-merge-'.$language];
        }

        return $changes;
    }

    /** @return array<string, int> language → WordPress post id, from the connector's Polylang translations */
    private static function translations(DigitalAsset $site, int $postId): array
    {
        if ($postId <= 0 || ! SchemaState::hasTable('website_cms_object_snapshot')) {
            return [];
        }
        $meta = DB::table('website_cms_object_snapshot')->where('digital_asset_id', $site->id)->where('object_id', (string) $postId)->value('metadata');

        return array_map('intval', array_filter((array) (json_decode((string) $meta, true)['translations'] ?? []), fn ($id): bool => is_numeric($id) && (int) $id > 0));
    }

    private function assertMergeConnector(DigitalAsset $site): void
    {
        try {
            $connection = app(WordPressDraftWriter::class)->connection((int) $site->id);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['write' => $exception->getMessage()]);
        }
        $version = (string) data_get($connection->config, 'plugin_version', '0.0.0');
        $minimum = (string) config('moxdop-wordpress.merge_redirect_min_plugin_version', '1.9.0');
        if (version_compare($version, $minimum, '<')) {
            throw ValidationException::withMessages(['write' => $site->name.': WordPress Connector '.$version.'; 301 ile birleştirme (yönlendirme yalnızca MoxDOP eklentisine yazılır, sayfa taslağa alınır) için en az '
                .$minimum.' gerekli. Bağlayıcı ekranından eklentiyi güncelle.']);
        }
    }

    /**
     * @param  list<array{row: BrandClusterPage, main: Page, page: Page, share: float, recommendation: string, basis: string}>  $found
     * @return list<array{row: BrandClusterPage, main: Page, page: Page, share: float, recommendation: string, basis: string}>
     */
    private static function oneRedirectPerPage(array $found): array
    {
        $best = [];
        foreach ($found as $item) {
            if ($item['recommendation'] !== self::REDIRECT) {
                continue;
            }
            $pageId = (int) $item['page']->id;
            $rank = [self::isMoney($item['main']) ? 0 : 1, -(int) $item['row']->impressions_28d, (int) $item['row']->cluster_id];
            if (! isset($best[$pageId]) || $rank < $best[$pageId]['rank']) {
                $best[$pageId] = ['rank' => $rank, 'main' => (int) $item['main']->id];
            }
        }

        return array_values(array_filter($found, fn (array $item): bool => $item['recommendation'] !== self::REDIRECT
            || $best[(int) $item['page']->id]['main'] === (int) $item['main']->id));
    }

    /** @return array{0: string, 1: string} recommendation and its basis */
    private static function recommend(Page $main, Page $page, float $share, float $mainShare, bool $otherTarget, bool $hub = false): array
    {
        return match (true) {
            $hub => [self::DIFFERENTIATE, 'parent'],
            self::isMoney($page) && ! self::isMoney($main) => [self::REVIEW, 'service'],
            $share >= ClusterPageShares::LEAD && $share > $mainShare => [self::REVIEW, 'share'],
            $otherTarget => [self::DIFFERENTIATE, 'other_target'],
            $share >= ClusterPageShares::CONFLICT => [self::DIFFERENTIATE, 'traffic'],
            $page->category === 'lokasyon' && $main->category !== 'lokasyon' => [self::DIFFERENTIATE, 'location'],
            ! self::sameNeed($main, $page) => [self::DIFFERENTIATE, 'distinct'],
            default => [self::REDIRECT, 'low'],
        };
    }

    /** @param  array{row: BrandClusterPage, main: Page, page: Page, share: float, recommendation: string, basis: string}  $item */
    private function upsert(DigitalAsset $site, Brand $brand, array $item, array $clusterRowIds): Suggestion
    {
        ['row' => $row, 'main' => $main, 'page' => $page, 'share' => $share, 'recommendation' => $recommendation, 'basis' => $basis] = $item;
        $why = self::sentence(['recommendation' => $recommendation, 'basis' => $basis, 'share' => $share], self::pageName($page), self::pageName($main));
        $fingerprint = hash('sha256', implode('|', [$brand->id, 'cluster-overlap', $row->cluster_id, $main->id, $page->id]));
        $suggestion = Suggestion::query()->where('brand_id', $brand->id)->where('fingerprint', $fingerprint)->first()
            ?? $this->legacy($brand, $clusterRowIds, $page) ?? new Suggestion;
        $material = hash('sha256', $recommendation.'|'.$main->id);
        $gone = $suggestion->status === Suggestion::APPLIED && $suggestion->applied_at === null && $suggestion->operator_note === self::GONE;
        // An approval that was never sent (old "Onaylandı · uygulanacak") follows the new recommendation too.
        $approvedUnsent = $suggestion->status === Suggestion::APPROVED && ! self::mergePending($suggestion);
        $reopen = $gone || ((in_array($suggestion->status, [Suggestion::DISMISSED, Suggestion::APPLIED], true) || $approvedUnsent) && $suggestion->material_hash !== $material);
        $suggestion->forceFill([
            'brand_id' => $brand->id, 'channel' => 'search', 'decision_key' => self::DECISION, 'fingerprint' => $fingerprint, 'material_hash' => $material,
            'title' => mb_substr(self::heading(['recommendation' => $recommendation], (string) $row->cluster->name), 0, 160), 'reason' => mb_substr($why, 0, 600),
            'priority' => $recommendation === self::REDIRECT ? 2 : 3,
            'evidence' => [['kind' => 'overlap', 'value' => $why, 'source' => $share > 0 ? 'Search Console + sayfa içeriği' : 'sayfa içeriği']],
            'action_type' => self::TYPE, 'target_type' => 'page', 'target_id' => (int) $page->id, 'page_id' => (int) $page->id, 'cluster_id' => (int) $row->cluster_id,
            'action' => array_merge((array) $suggestion->action, ['site_id' => (int) $site->id, 'row_id' => (int) $row->id, 'main_page_id' => (int) $main->id,
                'main_url' => (string) $main->url, 'overlap_url' => (string) $page->url, 'recommendation' => $recommendation, 'basis' => $basis, 'share' => $share]),
            'status' => $suggestion->exists && ! $reopen ? $suggestion->status : Suggestion::OPEN,
            'first_seen_at' => $suggestion->first_seen_at ?? now(), 'last_seen_at' => now(),
        ] + ($gone ? ['operator_note' => null, 'resolved_at' => null] : []))->save();

        return $suggestion;
    }

    /**
     * Before 2026-10-05 the fingerprint carried the language row, so one pair could have a suggestion per row. The one
     * the operator decided on (merged, kept apart, snoozed) moves over to the new fingerprint; the others close as gone.
     *
     * @param  list<int>  $clusterRowIds
     */
    private function legacy(Brand $brand, array $clusterRowIds, Page $page): ?Suggestion
    {
        $fingerprints = array_map(fn (int $rowId): string => hash('sha256', implode('|', [$brand->id, 'cluster-overlap', $rowId, $page->id])), $clusterRowIds);

        return Suggestion::query()->where('brand_id', $brand->id)->whereIn('fingerprint', $fingerprints)->orderBy('id')->get()
            ->sortBy(fn (Suggestion $s): int => match (true) {
                $s->status === Suggestion::DISMISSED, $s->status === Suggestion::APPLIED && $s->applied_at !== null => 0,
                $s->status === Suggestion::SNOOZED => 1,
                default => 2,
            })->first();
    }

    /**
     * The row's language (or, on a language-less row, its main page's) and the page's must match when both are known,
     * and so must the language prefix of the paths ("/en/…" ↔ "/…"): a TR page ↔ EN page is a translation, not an overlap.
     */
    /**
     * Overlaps are found in the site's main language only (yakup, 2026-10-12): other languages are translations of
     * the main-language pages (Polylang), so the same overlap would come back once per language, under the cluster's
     * Turkish name. The main-language decision (301, Ayrıştır, ana sayfa) is then carried to the translations by hand.
     */
    public static function mainLanguage(?string $primary, string $rowLanguage, Page $main): bool
    {
        $language = strtolower($rowLanguage !== '' ? $rowLanguage : (string) $main->language);
        $prefix = self::pathLanguage($main);
        if ($primary === null) {
            return $prefix === '';
        }
        $primary = strtolower($primary);

        return ($language === '' || $language === $primary) && ($prefix === '' || $prefix === $primary);
    }

    /**
     * Open overlaps found earlier in a language other than the site's main one are closed (one-off, after the rule
     * above; a later sync would close them too).
     *
     * @return int closed
     */
    public static function retireOtherLanguages(): int
    {
        $closed = 0;
        $primary = [];
        Suggestion::query()->where('decision_key', self::DECISION)->whereIn('status', [Suggestion::OPEN, Suggestion::RECHECK, Suggestion::SNOOZED])
            ->orderBy('id')->each(function (Suggestion $suggestion) use (&$closed, &$primary): void {
                $site = DigitalAsset::query()->find((int) data_get($suggestion->action, 'site_id'));
                $main = Page::query()->find((int) data_get($suggestion->action, 'main_page_id'));
                $row = BrandClusterPage::query()->find((int) data_get($suggestion->action, 'row_id'));
                if ($site === null || $main === null) {
                    return;
                }
                $primary[(int) $site->id] ??= SiteScope::primaryLanguage($site) ?? '';
                if (! self::mainLanguage($primary[(int) $site->id] !== '' ? $primary[(int) $site->id] : null, (string) ($row?->language ?? ''), $main)) {
                    $suggestion->forceFill(['status' => Suggestion::APPLIED, 'resolved_at' => now(), 'operator_note' => 'Sitenin ana dili dışında; çeviriler ana dildeki karara uyar.'])->save();
                    $closed++;
                }
            });

        return $closed;
    }

    private static function sameLanguage(string $language, Page $main, Page $page): bool
    {
        $language = strtolower($language);
        $pageLanguage = strtolower((string) $page->language);
        if (self::pathLanguage($main) !== self::pathLanguage($page)) {
            return false;
        }

        return $language === '' || $pageLanguage === '' || $language === $pageLanguage;
    }

    /** "/en/what-is/" → "en"; "" without a language segment. */
    private static function pathLanguage(Page $page): string
    {
        $first = explode('/', trim(self::path($page), '/'))[0];

        return preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $first) === 1 ? strtolower($first) : '';
    }

    /** Words that do not change what a page is about: question words, fillers, "tedavi / uygulama" style nouns. */
    private const array WEAK_WORDS = [
        'mi', 'mu', 'midir', 'mudur', 'nedir', 'ne', 'nelerdir', 'neler', 'nasil', 'nasildir', 'hangi', 'kadar', 'ile', 've', 'veya', 'icin', 'bir',
        'olur', 'olurmu', 'gerekir', 'gerekli', 'sart', 'sartmi', 'lazim', 'hakkinda', 'rehberi', 'rehber', 'merkezi', 'klinigi', 'fiyat', 'fiyati', 'fiyatlari',
        'what', 'is', 'are', 'the', 'a', 'an', 'and', 'or', 'in', 'of', 'for', 'to', 'how', 'does', 'do', 'can', 'it', 'be', 'with', 'on', 'at', 'by', 'about', 'guide',
    ];

    /** Prefixes of words naming the kind of page, not its subject ("tedavisi", "uygulaması", "treatment"). */
    private const array WEAK_PREFIXES = ['tedavi', 'uygulama', 'hizmet', 'treatment', 'procedure', 'application', 'service'];

    /**
     * Rule (yakup, 2026-10-09 "çakışma tespitleri hatalı"): a 301 only between pages about the same thing. Every subject
     * word of the page's address must also be in the main page's (after dropping question words, "tedavi / uygulama"
     * nouns and place names), at least half of their words are shared, and no number differs (All-on-4 ≠ All-on-6).
     * "Tek seansta implant", "implant sonrası beslenme" or "kanal tedavisi: sinir alınır mı" are not "implant" or
     * "kanal tedavisi nasıl yapılır": each answers its own question and stays.
     */
    public static function sameNeed(Page $main, Page $page): bool
    {
        $a = self::subject($main);
        $b = self::subject($page);
        if ($a === [] || $b === []) {
            return false;
        }
        $numbers = fn (array $words): array => array_values(array_filter($words, fn (string $w): bool => ctype_digit($w)));
        if ($numbers($a) !== [] && $numbers($b) !== [] && $numbers($a) !== $numbers($b)) {
            return false;
        }
        $shared = array_intersect($b, $a);

        return array_diff($b, $a) === [] && count($shared) / count(array_unique(array_merge($a, $b))) >= 0.5;
    }

    /** @return list<string> subject words of the page's last path segment, stemmed to 5 letters */
    private static function subject(Page $page): array
    {
        $slug = urldecode((string) last(array_filter(explode('/', trim(self::path($page), '/')))));
        $words = [];
        foreach (preg_split('/[^a-z0-9]+/', SeoText::fold(str_replace(['-', '_'], ' ', $slug))) ?: [] as $word) {
            if ($word === '' || in_array($word, self::WEAK_WORDS, true) || LocationOptions::describe($word) !== []) {
                continue;
            }
            foreach (self::WEAK_PREFIXES as $prefix) {
                if (str_starts_with($word, $prefix)) {
                    continue 2;
                }
            }
            $words[] = ctype_digit($word) ? $word : mb_substr($word, 0, 5);
        }

        return array_values(array_unique($words));
    }

    /** Home and language home pages, contact / about / legal pages. */
    private static function never(Page $page): bool
    {
        $path = '/'.trim(self::path($page), '/');

        return $path === '/' || self::pathLanguage($page) !== '' && substr_count(trim($path, '/'), '/') === 0
            || preg_match(ClusterAudit::NEVER_CANDIDATE, $path) === 1;
    }

    /** A page tied (adım 1) only to other services of the brand answers another need. @param  list<int>  $services */
    private static function otherService(array $services, int $serviceId): bool
    {
        return $services !== [] && ! in_array($serviceId, $services, true);
    }

    /**
     * Paths that other pages of the site sit under ("/tedaviler/endodonti/" for "/tedaviler/endodonti/izmir-kanal-tedavisi/"):
     * branch pages. yakup, 2026-12-04: the Endodonti branch page of Avrupadent was 301d into its own child page because
     * its slug words were a subset of the child's. A branch page is never merged, whatever its traffic.
     *
     * @param  list<string>  $paths
     * @return array<string, true>
     */
    public static function hubPaths(array $paths): array
    {
        $hubs = [];
        foreach ($paths as $path) {
            $segments = array_values(array_filter(explode('/', trim($path, '/')), fn (string $s): bool => $s !== ''));
            for ($i = 1; $i < count($segments); $i++) {
                $hubs[self::hubKey('/'.implode('/', array_slice($segments, 0, $i)).'/')] = true;
            }
        }

        return $hubs;
    }

    public static function hubKey(string $path): string
    {
        return mb_strtolower('/'.trim(rawurldecode($path), '/').'/');
    }

    /** The page is a branch page: another page of its site lives under its address. */
    public static function isHub(Page $page): bool
    {
        $key = self::hubKey(self::path($page));
        if ($key === '//' || $page->website_asset_id === null) {
            return false;
        }

        return Page::query()->where('website_asset_id', $page->website_asset_id)->whereKeyNot($page->id)->get(['id', 'url', 'path'])
            ->contains(fn (Page $other): bool => str_starts_with(self::hubKey(self::path($other)), $key) && self::hubKey(self::path($other)) !== $key);
    }

    private static function isMoney(Page $page): bool
    {
        return in_array($page->category, self::MONEY, true)
            || ($page->category === null && SitePagesReader::pathCategory(self::path($page)) === 'hizmet');
    }

    private static function path(Page $page): string
    {
        return '/'.ltrim((string) ($page->path ?: SeoText::urlPath((string) $page->url)), '/');
    }
}
