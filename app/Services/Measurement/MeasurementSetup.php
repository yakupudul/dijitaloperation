<?php

namespace App\Services\Measurement;

use App\Models\Brand;
use App\Models\CoreIntegration;
use App\Models\DigitalAsset;
use App\Services\Ads\SupersededAdAccounts;
use App\Services\Integrations\Google\GoogleApiClient;
use App\Services\Integrations\Google\GoogleMeasurement;
use App\Support\AssetIntent;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Ölçüm kurulumu (yakup 2026-11-13: "mevcut tüm siteler için ve sonraki siteler için", Google Ads writes allowed for
 * conversion setup only). One standard for every brand website:
 *
 *  - GA4: a property (an existing bound one is reused), its web stream, three key events (phone_click, whatsapp_click,
 *    generate_lead), 14-month data retention and the Google Ads link.
 *  - Google Ads: three WEBPAGE conversion actions ("MoxDOP · …"). A category that already has a working primary action
 *    gets ours as secondary, so bidding never counts twice.
 *  - Tag Manager: a web container (an existing one is reused), the Google tag, click triggers for tel: and WhatsApp
 *    links, a form listener (Contact Form 7, Elementor, WPForms, Fluent Forms, Gravity Forms) and the GA4 event and
 *    Ads conversion tags, then a published version.
 *  - Search Console: the site is added; verification runs once the container is live on the site (action verify).
 *
 * Every step is a create step: nothing is updated or removed in an account (except GA4 retention), and an item that
 * already exists by name is skipped, so a run can be repeated safely. A site whose GA4 property or container already
 * measures conversions of its own is only reported unless the caller says allow_existing.
 */
final class MeasurementSetup
{
    public const string PREFIX = 'MoxDOP · ';

    /** The standard: our GA4 event, its Ads category and the GTM trigger that fires it. */
    public const array EVENTS = [
        'phone_click' => ['label' => 'Telefon tıklaması', 'ads_category' => 'PHONE_CALL_LEAD'],
        'whatsapp_click' => ['label' => 'WhatsApp tıklaması', 'ads_category' => 'CONTACT'],
        'generate_lead' => ['label' => 'Form gönderimi', 'ads_category' => 'SUBMIT_LEAD_FORM'],
    ];

    private const string GA = 'https://analyticsadmin.googleapis.com/v1beta/';

    private const string GTM = 'https://tagmanager.googleapis.com/tagmanager/v2/';

    private const string ALL_PAGES = '2147479553';

    /**
     * Tag Manager API allows about 15 queries a minute per user (0.25 QPS). Every GTM call waits its turn (shared
     * across requests through the cache), a 429 pauses the run until the next minute window, and the account / container lists
     * are kept for a while, so action=accounts followed by apply does not read them twice.
     */
    private const int GTM_GAP_MS = 4100;

    private const int GTM_QUOTA_WAIT_SECONDS = 61;

    private const int GTM_LIST_CACHE_MINUTES = 30;

    /**
     * MCP clients give a tool call about 60 seconds. A run that would wait past this budget for the Tag Manager quota
     * stops with what it did so far; every step is create-only and skips what exists, so the same call simply goes on.
     */
    private const int TIME_BUDGET_SECONDS = 40;

    private ?float $deadline = null;

    /** @var array<string, array{label: string, ads_category: string}> the events of this run (all three unless `events` narrows it) */
    private array $events = self::EVENTS;

    public function __construct(private readonly GoogleApiClient $google, private readonly GoogleMeasurement $measurement) {}

    /**
     * What the brand has today: website, bound GA4 / Search Console / Ads, the tags on the home page, the Ads
     * conversion actions and which measurement permissions the connection still lacks.
     *
     * @return array<string, mixed>
     */
    public function status(Brand $brand, ?int $siteId = null): array
    {
        $site = $this->website($brand, $siteId);
        $bound = $this->bindings($brand, $siteId);
        $url = $site !== null ? $this->siteUrl($site) : null;
        $out = [
            'brand' => ['id' => $brand->id, 'name' => $brand->name],
            'website' => $url,
            'bound' => $bound,
            'missing_permissions' => $this->measurement->missing(),
            'connect_url' => $this->measurement->missing() !== [] ? $this->measurement->connectUrl() : null,
            'site_tags' => $url !== null ? $this->siteTags($url) : null,
        ];
        if (($bound['google_ads'] ?? null) !== null) {
            try {
                $out['ads_conversions'] = $this->adsConversions($bound['google_ads']['customer_id'], $bound['google_ads']['login_customer_id']);
            } catch (Throwable $e) {
                $out['ads_conversions_error'] = $e->getMessage();
            }
        }
        if (($bound['ga4'] ?? null) !== null) {
            try {
                $property = $this->propertyId($bound['ga4']);
                $out['ga4_streams'] = collect($this->list(self::GA.'properties/'.$property.'/dataStreams', 'dataStreams'))
                    ->map(fn (array $s): array => ['name' => $s['displayName'] ?? '', 'uri' => data_get($s, 'webStreamData.defaultUri'), 'measurement_id' => data_get($s, 'webStreamData.measurementId')])->all();
                $out['ga4_key_events'] = collect($this->list(self::GA.'properties/'.$property.'/keyEvents', 'keyEvents'))->pluck('eventName')->values()->all();
            } catch (Throwable $e) {
                $out['ga4_error'] = $e->getMessage();
            }
        }

        return $out;
    }

    /**
     * The GA4 accounts (with their properties) and Tag Manager accounts (with their containers) the connection sees.
     * Options: gtm_account (only that account's containers), containers=false (GTM account list only). A Tag Manager
     * error part way returns what was read plus gtm_error.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function accounts(array $options = []): array
    {
        $this->deadline = now()->getTimestampMs() / 1000 + self::TIME_BUDGET_SECONDS;
        $ga4 = collect($this->list(self::GA.'accountSummaries', 'accountSummaries', ['pageSize' => 200]))
            ->map(fn (array $a): array => [
                'account' => $a['account'] ?? '', 'name' => $a['displayName'] ?? '',
                'properties' => collect($a['propertySummaries'] ?? [])->map(fn (array $p): string => ($p['property'] ?? '').' '.($p['displayName'] ?? ''))->values()->all(),
            ])->values()->all();
        $only = preg_replace('/\D+/', '', (string) ($options['gtm_account'] ?? '')) ?: null;
        $withContainers = (bool) ($options['containers'] ?? true);
        $gtm = [];
        $error = null;
        try {
            foreach ($this->gtmAccounts() as $account) {
                if ($only !== null && (string) $account['accountId'] !== $only) {
                    continue;
                }
                $row = ['account_id' => $account['accountId'], 'name' => $account['name'] ?? ''];
                if ($withContainers) {
                    $row['containers'] = collect($this->gtmContainers((string) $account['accountId']))
                        ->map(fn (array $c): array => ['container_id' => $c['containerId'], 'public_id' => $c['publicId'] ?? '', 'name' => $c['name'] ?? '', 'domains' => $c['domainName'] ?? []])->values()->all();
                }
                $gtm[] = $row;
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return ['ga4' => $ga4, 'gtm' => $gtm] + ($error !== null ? ['gtm_error' => $error] : []) + ['missing_permissions' => $this->measurement->missing()];
    }

    /**
     * Runs the standard for one brand. Options: ga4_account (accounts/N, for a new property), property_id (reuse),
     * gtm_account (N), container_id (reuse), skip_ads, allow_existing, publish (default true).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function apply(Brand $brand, array $options = []): array
    {
        $this->deadline = now()->getTimestampMs() / 1000 + self::TIME_BUDGET_SECONDS;
        $log = ['created' => [], 'skipped' => [], 'warnings' => []];
        try {
            return $this->runApply($brand, $options, $log);
        } catch (GtmQuotaPause $e) {
            return $log + ['stopped' => true, 'paused' => true, 'reason' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $log
     * @return array<string, mixed>
     */
    private function runApply(Brand $brand, array $options, array &$log): array
    {
        if (($missing = $this->measurement->missing()) !== []) {
            throw new RuntimeException('Google bağlantısında ölçüm yetkileri eksik; önce "Ölçüm kurulumunu bağla": '.$this->measurement->connectUrl());
        }
        $siteId = isset($options['site_id']) ? (int) $options['site_id'] : null;
        $site = $this->website($brand, $siteId) ?? throw new RuntimeException('Markanın web sitesi kaydı yok.');
        $url = $this->siteUrl($site);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $bound = $this->bindings($brand, $siteId);
        $allowExisting = (bool) ($options['allow_existing'] ?? false);
        // `events` narrows the run to some of the standard (a site that already counts WhatsApp gets only the rest).
        $only = array_values(array_intersect((array) ($options['events'] ?? []), array_keys(self::EVENTS)));
        $this->events = $only === [] ? self::EVENTS : array_intersect_key(self::EVENTS, array_flip($only));

        // 1. GA4 property + web stream.
        $property = isset($options['property_id']) ? preg_replace('/\D+/', '', (string) $options['property_id'])
            : ($bound['ga4'] !== null ? $this->propertyId($bound['ga4']) : null);
        if ($property === null || $property === '') {
            $account = (string) ($options['ga4_account'] ?? '');
            if (preg_match('#^accounts/\d+$#', $account) !== 1) {
                throw new RuntimeException('Bu markaya bağlı GA4 mülkü yok: yeni mülk için ga4_account (accounts/N) ver; hesaplar için action=accounts.');
            }
            $property = $this->propertyForHost($account, $host);
        }
        if ($property !== null && $property !== '' && ! isset($options['property_id']) && $bound['ga4'] === null) {
            $log['skipped'][] = 'GA4 mülkü properties/'.$property.' (bu site için açılmış olan kullanıldı)';
        } elseif ($property === null || $property === '') {
            $account = (string) ($options['ga4_account'] ?? '');
            $created = $this->ok($this->write('post', self::GA.'properties', [
                'parent' => $account, 'displayName' => $host, 'timeZone' => 'Europe/Istanbul', 'currencyCode' => 'TRY',
            ]), 'GA4 mülkü');
            $property = str_replace('properties/', '', (string) $created['name']);
            $log['created'][] = 'GA4 mülkü properties/'.$property;
        }
        $stream = collect($this->list(self::GA.'properties/'.$property.'/dataStreams', 'dataStreams'))
            ->first(fn (array $s): bool => ($s['type'] ?? '') === 'WEB_DATA_STREAM' && $this->sameHost((string) data_get($s, 'webStreamData.defaultUri'), $host));
        if ($stream === null) {
            $stream = $this->ok($this->write('post', self::GA.'properties/'.$property.'/dataStreams', [
                'type' => 'WEB_DATA_STREAM', 'displayName' => $host, 'webStreamData' => ['defaultUri' => 'https://'.$host],
            ]), 'GA4 web akışı');
            $log['created'][] = 'GA4 web akışı '.data_get($stream, 'webStreamData.measurementId');
        }
        $measurementId = (string) data_get($stream, 'webStreamData.measurementId');

        $keyEvents = collect($this->list(self::GA.'properties/'.$property.'/keyEvents', 'keyEvents'))->pluck('eventName')->all();
        $foreign = array_values(array_diff($keyEvents, array_keys(self::EVENTS), ['purchase']));
        if ($foreign !== [] && ! $allowExisting) {
            return $log + ['stopped' => true, 'reason' => 'GA4 mülkünde zaten dönüşüm sayan olaylar var ('.implode(', ', $foreign).'). Çift sayım olmasın diye durdum; bilerek eklemek için allow_existing=true.', 'property' => 'properties/'.$property, 'measurement_id' => $measurementId];
        }
        // key_events=false: the property already counts these as its own key events; ours are sent as plain events.
        foreach (($options['key_events'] ?? true) ? array_keys($this->events) : [] as $event) {
            if (in_array($event, $keyEvents, true)) {
                $log['skipped'][] = 'GA4 anahtar etkinlik '.$event;

                continue;
            }
            $this->ok($this->write('post', self::GA.'properties/'.$property.'/keyEvents', ['eventName' => $event, 'countingMethod' => 'ONCE_PER_EVENT']), 'GA4 anahtar etkinlik');
            $log['created'][] = 'GA4 anahtar etkinlik '.$event;
        }
        try {
            $this->ok($this->write('patch', self::GA.'properties/'.$property.'/dataRetentionSettings?updateMask=eventDataRetention', ['eventDataRetention' => 'FOURTEEN_MONTHS']), 'GA4 saklama süresi');
        } catch (Throwable $e) {
            $log['warnings'][] = $e->getMessage();
        }

        // 2. Tag Manager container and its workspace (checked before anything is created in Ads).
        $container = $this->container($options, $host, $url, $log);
        $base = self::GTM.'accounts/'.$container['accountId'].'/containers/'.$container['containerId'];
        $workspaces = $this->list($base.'/workspaces', 'workspace');
        $workspace = collect($workspaces)->firstWhere('name', 'Default Workspace') ?? ($workspaces[0] ?? throw new RuntimeException('GTM çalışma alanı bulunamadı.'));
        $ws = $base.'/workspaces/'.$workspace['workspaceId'];
        $tags = $this->list($ws.'/tags', 'tag');
        $foreignTags = collect($tags)->reject(fn (array $t): bool => str_starts_with((string) ($t['name'] ?? ''), self::PREFIX))
            ->filter(fn (array $t): bool => in_array($t['type'] ?? '', ['gaawe', 'awct', 'html', 'ua'], true))->pluck('name')->values()->all();
        if ($foreignTags !== [] && ! $allowExisting) {
            return $log + ['stopped' => true, 'reason' => 'GTM kapsayıcısında zaten olay / dönüşüm etiketleri var ('.implode(', ', array_slice($foreignTags, 0, 8)).'). Çift sayım olmasın diye durdum; bilerek eklemek için allow_existing=true.', 'container' => $container['publicId'], 'measurement_id' => $measurementId];
        }
        // 3. Google Ads conversion actions (+ the GA4 link), then the GTM standard and its publication.
        $ads = ! ($options['skip_ads'] ?? false) ? $bound['google_ads'] : null;
        $conversions = [];
        if ($ads !== null) {
            try {
                $conversions = $this->adsSetup($ads['customer_id'], $ads['login_customer_id'], $log);
            } catch (Throwable $e) {
                $log['warnings'][] = $e->getMessage();
            }
            try {
                $links = collect($this->list(self::GA.'properties/'.$property.'/googleAdsLinks', 'googleAdsLinks'))->pluck('customerId')->all();
                if (! in_array($ads['customer_id'], $links, true)) {
                    $this->ok($this->write('post', self::GA.'properties/'.$property.'/googleAdsLinks', ['customerId' => $ads['customer_id']]), 'GA4 - Google Ads bağlantısı');
                    $log['created'][] = 'GA4 - Google Ads bağlantısı '.$ads['customer_id'];
                }
            } catch (Throwable $e) {
                $log['warnings'][] = $e->getMessage();
            }
        }

        // A Google tag already hard-coded on the site with the same id must not be loaded twice (double page views).
        $hardCoded = in_array($measurementId, $this->siteTags($url)['ga4'] ?? [], true);
        if ($hardCoded) {
            $log['skipped'][] = 'GTM Google etiketi ('.$measurementId.' sitede zaten kodla yüklü)';
        }
        $changed = $this->gtmStandard($ws, $tags, $measurementId, $conversions, $log, $hardCoded);

        // A run paused by the quota after its GTM writes finds nothing new to create: its unpublished workspace
        // changes still need the version below.
        if (! $changed && ($options['publish'] ?? true)) {
            $changed = (array) ($this->ok($this->paced($ws.'/status', fn (): Response => $this->google->get($this->integration(), $ws.'/status')), 'GTM çalışma alanı durumu')['workspaceChange'] ?? []) !== [];
        }
        $published = null;
        if ($changed && ($options['publish'] ?? true)) {
            // Version and publish go together: never leave a created version unpublished for lack of time.
            $this->withinBudget(2 * self::GTM_GAP_MS / 1000 + 5);
            $version = $this->ok($this->write('post', $ws.':create_version', ['name' => 'MoxDOP ölçüm standardı '.now('Europe/Istanbul')->format('Y-m-d H:i'), 'notes' => 'GA4 + Google Ads dönüşümleri: telefon, WhatsApp, form.']), 'GTM sürümü');
            $versionId = (string) data_get($version, 'containerVersion.containerVersionId');
            if ($versionId === '') {
                throw new RuntimeException('GTM sürümü oluşmadı: '.json_encode(data_get($version, 'compilerError') ?? $version));
            }
            $this->ok($this->write('post', $base.'/versions/'.$versionId.':publish'), 'GTM yayını');
            $published = $versionId;
            $log['created'][] = 'GTM sürüm '.$versionId.' yayında';
        }

        // 4. Search Console site (verification comes after the container is on the site).
        if ($bound['search_console'] === null) {
            try {
                $this->ok($this->write('put', 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode('https://'.$host.'/')), 'Search Console sitesi');
                $log['created'][] = 'Search Console sitesi https://'.$host.'/';
            } catch (Throwable $e) {
                $log['warnings'][] = $e->getMessage();
            }
        }

        $onSite = $this->siteTags($url);

        return $log + [
            'stopped' => false,
            'website' => $url,
            'property' => 'properties/'.$property,
            'measurement_id' => $measurementId,
            'container' => $container['publicId'],
            'published_version' => $published,
            'ads_conversions' => $conversions,
            'site_has_container' => in_array($container['publicId'], $onSite['gtm'] ?? [], true),
            'site_tags' => $onSite,
            'next' => in_array($container['publicId'], $onSite['gtm'] ?? [], true)
                ? 'Kapsayıcı sitede. Search Console doğrulaması için action=verify.'
                : 'Kapsayıcıyı siteye koy (WordPress: site-tool ile GTM4WP eklentisi, ya da temaya kod), sonra action=verify.',
        ];
    }

    /**
     * Ölçüm onarımı (yakup 2026-11-15): Google Ads conversion tags in an existing container whose Conversion ID carries
     * the "AW-" prefix never reach Google Ads (OPC Klinik: WhatsApp and form tags, 0 conversions on 58k TL). Only that
     * field is rewritten to the bare number, then the workspace is versioned and published. dry_run=true only lists.
     *
     * @param  array<string, mixed>  $options  gtm_account, container_id, dry_run, publish
     * @return array<string, mixed>
     */
    public function fixConversionIds(array $options): array
    {
        $this->deadline = now()->getTimestampMs() / 1000 + self::TIME_BUDGET_SECONDS;
        $account = preg_replace('/\D+/', '', (string) ($options['gtm_account'] ?? '')) ?: null;
        $containerId = preg_replace('/\D+/', '', (string) ($options['container_id'] ?? '')) ?: null;
        if ($account === null || $containerId === null) {
            throw new RuntimeException('gtm_account ve container_id gerekli (action=accounts).');
        }
        try {
            $base = self::GTM.'accounts/'.$account.'/containers/'.$containerId;
            $workspaces = $this->list($base.'/workspaces', 'workspace');
            $workspace = collect($workspaces)->firstWhere('name', 'Default Workspace') ?? ($workspaces[0] ?? throw new RuntimeException('GTM çalışma alanı bulunamadı.'));
            $ws = $base.'/workspaces/'.$workspace['workspaceId'];
            $fixed = [];
            // The id is often kept in a Constant variable ({{AW id}}): a constant holding "AW-123" is left as it is (the
            // Google tag needs that form) and the tag is pointed at a constant holding the bare number, or at the number.
            $constants = collect($this->list($ws.'/variables', 'variable'))->filter(fn (array $v): bool => ($v['type'] ?? '') === 'c')
                ->mapWithKeys(fn (array $v): array => [(string) $v['name'] => trim((string) (collect((array) ($v['parameter'] ?? []))->firstWhere('key', 'value')['value'] ?? ''))]);
            foreach ($this->list($ws.'/tags', 'tag') as $tag) {
                if (($tag['type'] ?? '') !== 'awct') {
                    continue;
                }
                $params = (array) ($tag['parameter'] ?? []);
                $changed = false;
                foreach ($params as $i => $param) {
                    if (($param['key'] ?? '') !== 'conversionId') {
                        continue;
                    }
                    $value = trim((string) ($param['value'] ?? ''));
                    if (preg_match('/^\{\{(.+)\}\}$/', $value, $ref) === 1 && $constants->has($ref[1])) {
                        $value = (string) $constants->get($ref[1]);
                    }
                    if (preg_match('/^AW-(\d+)$/i', $value, $m) === 1) {
                        $numeric = $constants->search($m[1], true);
                        $params[$i]['value'] = is_string($numeric) ? '{{'.$numeric.'}}' : $m[1];
                        $changed = true;
                    }
                }
                if (! $changed) {
                    continue;
                }
                $fixed[] = ['tag' => (string) ($tag['name'] ?? $tag['tagId']), 'tag_id' => (string) $tag['tagId']];
                if (! ($options['dry_run'] ?? false)) {
                    $tag['parameter'] = array_values($params);
                    $url = $ws.'/tags/'.$tag['tagId'];
                    $this->ok($this->paced($url, fn (): Response => $this->google->updateGtmConversionTag($this->integration(), $url, $tag)), 'GTM etiket düzeltmesi');
                }
            }
            // A run whose publication failed left its version unpublished: publish that version (ours only).
            if ($fixed === [] && ! ($options['dry_run'] ?? false) && ($options['publish'] ?? true)) {
                $latest = $this->ok($this->paced($base.'/version_headers:latest', fn (): Response => $this->google->get($this->integration(), $base.'/version_headers:latest')), 'GTM son sürüm');
                $live = $this->ok($this->paced($base.'/versions:live', fn (): Response => $this->google->get($this->integration(), $base.'/versions:live')), 'GTM yayındaki sürüm');
                $latestId = (string) ($latest['containerVersionId'] ?? '');
                if ($latestId !== '' && $latestId !== (string) ($live['containerVersionId'] ?? '') && str_starts_with((string) ($latest['name'] ?? ''), 'MoxDOP dönüşüm kimliği düzeltmesi')) {
                    $this->ok($this->write('post', $base.'/versions/'.$latestId.':publish'), 'GTM yayını');

                    return ['fixed' => [], 'dry_run' => false, 'published_version' => $latestId, 'note' => 'Önceki çalışmanın yayınlanmamış sürümü yayınlandı.'];
                }
            }
            if ($fixed === [] || ($options['dry_run'] ?? false) || ! ($options['publish'] ?? true)) {
                return ['fixed' => $fixed, 'dry_run' => (bool) ($options['dry_run'] ?? false), 'published_version' => null];
            }
            $this->withinBudget(2 * self::GTM_GAP_MS / 1000 + 5);
            $version = $this->ok($this->write('post', $ws.':create_version', ['name' => 'MoxDOP dönüşüm kimliği düzeltmesi '.now('Europe/Istanbul')->format('Y-m-d H:i'), 'notes' => 'Google Ads dönüşüm etiketlerinde "AW-" önekli Dönüşüm Kimliği sayıya çevrildi.']), 'GTM sürümü');
            $versionId = (string) data_get($version, 'containerVersion.containerVersionId');
            if ($versionId === '') {
                throw new RuntimeException('GTM sürümü oluşmadı: '.json_encode(data_get($version, 'compilerError') ?? $version));
            }
            $this->ok($this->write('post', $base.'/versions/'.$versionId.':publish'), 'GTM yayını');

            return ['fixed' => $fixed, 'dry_run' => false, 'published_version' => $versionId];
        } catch (GtmQuotaPause $e) {
            return ['stopped' => true, 'paused' => true, 'reason' => $e->getMessage()];
        }
    }

    /**
     * Search Console verification by the Tag Manager method (the container must be on the site), Analytics as fallback.
     *
     * @return array<string, mixed>
     */
    public function verify(Brand $brand, ?int $siteId = null): array
    {
        $site = $this->website($brand, $siteId) ?? throw new RuntimeException('Markanın web sitesi kaydı yok.');
        $host = (string) parse_url($this->siteUrl($site), PHP_URL_HOST);
        $errors = [];
        foreach (['TAG_MANAGER', 'ANALYTICS'] as $method) {
            $response = $this->write('post', 'https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod='.$method, ['site' => ['type' => 'SITE', 'identifier' => 'https://'.$host.'/']]);
            if ($response->successful()) {
                return ['verified' => true, 'method' => $method, 'site' => 'https://'.$host.'/', 'owners' => $response->json('owners')];
            }
            $errors[$method] = $this->error($response);
        }

        return ['verified' => false, 'site' => 'https://'.$host.'/', 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $log
     * @return array<string, array{action: string, send_to: string, primary: bool}>
     */
    private function adsSetup(string $customerId, string $login, array &$log): array
    {
        $existing = $this->adsConversions($customerId, $login);
        $ours = collect($existing)->keyBy('name');
        $create = [];
        foreach ($this->events as $event => $meta) {
            $name = self::PREFIX.$meta['label'];
            if ($ours->has($name)) {
                $log['skipped'][] = 'Ads dönüşümü '.$name;

                continue;
            }
            // A category that already has a working primary action (not ours) gets ours as secondary: never count twice.
            $taken = collect($existing)->contains(fn (array $c): bool => $c['category'] === $meta['ads_category'] && $c['primary'] && $c['status'] === 'ENABLED' && ! str_starts_with($c['name'], self::PREFIX));
            $create[] = [
                'name' => $name, 'type' => 'WEBPAGE', 'category' => $meta['ads_category'], 'status' => 'ENABLED',
                'countingType' => 'ONE_PER_CLICK', 'primaryForGoal' => ! $taken,
                'valueSettings' => ['defaultValue' => 1, 'alwaysUseDefaultValue' => false],
            ];
            $log['created'][] = 'Ads dönüşümü '.$name.($taken ? ' (ikincil: bu kategoride çalışan birincil dönüşüm var)' : '');
        }
        if ($create !== []) {
            $integration = $this->integration();
            $this->ok($this->google->createAdsConversionActions($integration, $customerId, $create, $login), 'Google Ads dönüşümü');
        }

        $rows = $this->adsSearch($customerId, $login, "SELECT conversion_action.name, conversion_action.primary_for_goal, conversion_action.tag_snippets FROM conversion_action WHERE conversion_action.name LIKE 'MoxDOP%' AND conversion_action.status = 'ENABLED'");
        $out = [];
        foreach ($this->events as $event => $meta) {
            $row = collect($rows)->first(fn (array $r): bool => data_get($r, 'conversionAction.name') === self::PREFIX.$meta['label']);
            $snippet = json_encode(data_get($row, 'conversionAction.tagSnippets', []));
            if ($row !== null && preg_match('#AW-(\d+)\\\\?/([\w-]+)#', (string) $snippet, $m) === 1) {
                $out[$event] = ['action' => self::PREFIX.$meta['label'], 'send_to' => 'AW-'.$m[1].'/'.$m[2], 'primary' => (bool) data_get($row, 'conversionAction.primaryForGoal')];
            }
        }

        return $out;
    }

    /** @return list<array{name: string, category: string, status: string, primary: bool, type: string}> */
    public function adsConversions(string $customerId, string $login): array
    {
        $rows = $this->adsSearch($customerId, $login, "SELECT conversion_action.name, conversion_action.category, conversion_action.status, conversion_action.primary_for_goal, conversion_action.type FROM conversion_action WHERE conversion_action.status != 'REMOVED'");

        return array_map(fn (array $r): array => [
            'name' => (string) data_get($r, 'conversionAction.name'),
            'category' => (string) data_get($r, 'conversionAction.category'),
            'status' => (string) data_get($r, 'conversionAction.status'),
            'primary' => (bool) data_get($r, 'conversionAction.primaryForGoal'),
            'type' => (string) data_get($r, 'conversionAction.type'),
        ], $rows);
    }

    /**
     * Birincil / ikincil (yakup's approvals 2026-11-17, karne belgesi): sets primary_for_goal of the named conversion
     * actions of the brand's Google Ads account, nothing else. Names must match exactly; an action already in the asked
     * state is left alone. Refused when it would leave the account without any enabled primary action (bidding would
     * have nothing to optimise for). dry_run only reports.
     *
     * @param  array<string, mixed>  $options  names: list<string>, primary: bool, dry_run: bool
     * @return array<string, mixed>
     */
    public function primaryForGoal(Brand $brand, array $options): array
    {
        $ads = $this->bindings($brand)['google_ads'];
        if ($ads === null) {
            throw new RuntimeException('Bu markaya bağlı Google Ads hesabı yok.');
        }
        $names = array_values(array_unique(array_filter(array_map(fn ($n): string => trim((string) $n), (array) ($options['names'] ?? [])))));
        if ($names === [] || ! array_key_exists('primary', $options)) {
            throw new RuntimeException('names (dönüşüm eylemi adları) ve primary (true / false) gerekli.');
        }
        $primary = (bool) $options['primary'];
        $rows = $this->adsSearch($ads['customer_id'], $ads['login_customer_id'], "SELECT conversion_action.resource_name, conversion_action.name, conversion_action.status, conversion_action.primary_for_goal, conversion_action.type, conversion_action.category, conversion_action.origin FROM conversion_action WHERE conversion_action.status != 'REMOVED'");
        $actions = collect($rows)->map(fn (array $r): array => [
            'resource' => (string) data_get($r, 'conversionAction.resourceName'),
            'name' => (string) data_get($r, 'conversionAction.name'),
            'status' => (string) data_get($r, 'conversionAction.status'),
            'primary' => (bool) data_get($r, 'conversionAction.primaryForGoal'),
            'goal' => (string) data_get($r, 'conversionAction.category').'~'.(string) data_get($r, 'conversionAction.origin'),
            // Google's own actions: their primary_for_goal cannot be written, only their goal's bidding use.
            'hosted' => (string) data_get($r, 'conversionAction.type') === 'GOOGLE_HOSTED' || str_starts_with((string) data_get($r, 'conversionAction.type'), 'SMART_CAMPAIGN_'),
        ]);
        $found = $actions->whereIn('name', $names);
        $hosted = $found->where('hosted', true);
        if ($hosted->isNotEmpty()) {
            $biddable = collect($this->adsSearch($ads['customer_id'], $ads['login_customer_id'], 'SELECT customer_conversion_goal.category, customer_conversion_goal.origin, customer_conversion_goal.biddable FROM customer_conversion_goal'))
                ->mapWithKeys(fn (array $r): array => [(string) data_get($r, 'customerConversionGoal.category').'~'.(string) data_get($r, 'customerConversionGoal.origin') => (bool) data_get($r, 'customerConversionGoal.biddable')]);
            $actions = $actions->map(fn (array $a): array => $a['hosted'] ? ['primary' => (bool) ($biddable[$a['goal']] ?? $a['primary'])] + $a : $a);
            $found = $actions->whereIn('name', $names);
        }
        $change = $found->where('primary', ! $primary)->values();
        $goals = $change->where('hosted', true)->pluck('goal')->unique()->values();
        foreach ($goals as $goal) {
            $others = $actions->where('goal', $goal)->where('status', 'ENABLED')->whereNotIn('name', $names)->pluck('name')->all();
            if ($others !== []) {
                throw new RuntimeException('Bu eylem Google\'ın kendi eylemi; ayarı hedef düzeyinde değişir ve aynı hedefteki şu eylemleri de etkiler: '.implode(', ', $others).'. Onları da listeye ekle ya da bu eylemi çıkar.');
            }
        }
        $result = [
            'customer_id' => $ads['customer_id'],
            'primary' => $primary,
            'changed' => $change->pluck('name')->all(),
            'unchanged' => $found->where('primary', $primary)->pluck('name')->values()->all(),
            'not_found' => array_values(array_diff($names, $found->pluck('name')->all())),
            'dry_run' => (bool) ($options['dry_run'] ?? false),
        ];
        if ($goals->isNotEmpty()) {
            $result['via_goal'] = $goals->all();
        }
        if (! $primary) {
            $left = $actions->where('status', 'ENABLED')->where('primary', true)->whereNotIn('name', $change->pluck('name')->all())->count();
            if ($left === 0 && $change->isNotEmpty()) {
                throw new RuntimeException('Bu değişiklik hesapta açık birincil dönüşüm bırakmıyor; teklif neye göre çalışacağını bilemez. Önce birincil kalacak eylemi belirle.');
            }
            $result['primary_left'] = $left;
        }
        if ($change->isEmpty() || $result['dry_run']) {
            return $result;
        }
        $direct = $change->where('hosted', false)->pluck('resource')->values()->all();
        if ($direct !== []) {
            $this->ok($this->google->setAdsConversionPrimary($this->integration(), $ads['customer_id'], $direct, $primary, $ads['login_customer_id']), 'Google Ads dönüşüm ayarı');
        }
        if ($goals->isNotEmpty()) {
            $pairs = $goals->map(fn (string $goal): array => ['category' => explode('~', $goal)[0], 'origin' => explode('~', $goal)[1]])->all();
            $this->ok($this->google->setAdsGoalBiddable($this->integration(), $ads['customer_id'], $pairs, $primary, $ads['login_customer_id']), 'Google Ads dönüşüm hedefi');
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function adsSearch(string $customerId, string $login, string $query): array
    {
        $response = $this->google->searchAds($this->integration(), $customerId, $query, $login);

        return array_values((array) ($this->ok($response, 'Google Ads okuma')['results'] ?? []));
    }

    /**
     * @param  list<array<string, mixed>>  $tags
     * @param  array<string, array{action: string, send_to: string, primary: bool}>  $conversions
     * @param  array<string, mixed>  $log
     */
    private function gtmStandard(string $ws, array $tags, string $measurementId, array $conversions, array &$log, bool $hardCoded = false): bool
    {
        $changed = false;
        $enabled = collect($this->list($ws.'/built_in_variables', 'builtInVariable'))->pluck('type')->all();
        $need = array_values(array_diff(['clickUrl', 'clickText', 'pageUrl'], $enabled));
        if ($need !== []) {
            $this->ok($this->write('post', $ws.'/built_in_variables?'.implode('&', array_map(fn (string $t): string => 'type='.$t, $need))), 'GTM yerleşik değişkenler');
            $changed = true;
        }

        $triggers = collect($this->list($ws.'/triggers', 'trigger'))->keyBy('name');
        $triggerIds = [];
        foreach (array_intersect_key($this->triggerDefinitions(), $this->events) as $event => $definition) {
            if ($triggers->has($definition['name'])) {
                $triggerIds[$event] = (string) $triggers[$definition['name']]['triggerId'];

                continue;
            }
            $created = $this->ok($this->write('post', $ws.'/triggers', $definition), 'GTM tetikleyici');
            $triggerIds[$event] = (string) $created['triggerId'];
            $log['created'][] = 'GTM tetikleyici '.$definition['name'];
            $changed = true;
        }

        $names = collect($tags)->pluck('name')->all();
        $hasGoogleTag = collect($tags)->contains(fn (array $t): bool => ($t['type'] ?? '') === 'googtag' && collect($t['parameter'] ?? [])->contains(fn (array $p): bool => ($p['key'] ?? '') === 'tagId' && ($p['value'] ?? '') === $measurementId));
        $ourGoogleTag = collect($tags)->first(fn (array $t): bool => ($t['name'] ?? '') === self::PREFIX.'Google etiketi (GA4)' && ($t['type'] ?? '') === 'googtag');
        if ($ourGoogleTag !== null && ! $hasGoogleTag) {
            $other = collect($ourGoogleTag['parameter'] ?? [])->firstWhere('key', 'tagId')['value'] ?? '';
            $log['warnings'][] = 'GTM etiketi "'.self::PREFIX.'Google etiketi (GA4)" başka bir kimliğe gidiyor ('.$other.'), bu kurulum '.$measurementId.' ile; sayfa görüntülemeleri ayrı mülke düşer, etiketi düzelt.';
        }
        $wanted = [];
        if (! $hasGoogleTag && ! $hardCoded) {
            $wanted[] = ['name' => self::PREFIX.'Google etiketi (GA4)', 'type' => 'googtag', 'parameter' => [$this->tpl('tagId', $measurementId)], 'firingTriggerId' => [self::ALL_PAGES]];
        }
        $wanted[] = ! isset($this->events['generate_lead']) ? null : ['name' => self::PREFIX.'Form dinleyici', 'type' => 'html', 'parameter' => [$this->tpl('html', $this->formListener()), ['type' => 'boolean', 'key' => 'supportDocumentWrite', 'value' => 'false']], 'firingTriggerId' => [self::ALL_PAGES]];
        if ($conversions !== []) {
            $wanted[] = ['name' => self::PREFIX.'Dönüşüm bağlayıcı', 'type' => 'gclidw', 'parameter' => [['type' => 'boolean', 'key' => 'enableCrossDomain', 'value' => 'false'], ['type' => 'boolean', 'key' => 'enableUrlPassthrough', 'value' => 'false']], 'firingTriggerId' => [self::ALL_PAGES]];
        }
        foreach ($this->events as $event => $meta) {
            $wanted[] = [
                'name' => self::PREFIX.'GA4 · '.$meta['label'], 'type' => 'gaawe', 'firingTriggerId' => [$triggerIds[$event]],
                'parameter' => [
                    $this->tpl('eventName', $event), $this->tpl('measurementIdOverride', $measurementId),
                    ['type' => 'boolean', 'key' => 'sendEcommerceData', 'value' => 'false'],
                    ['type' => 'list', 'key' => 'eventSettingsTable', 'list' => [['type' => 'map', 'map' => [$this->tpl('parameter', 'link_url'), $this->tpl('parameterValue', '{{Click URL}}')]]]],
                ],
            ];
            if (isset($conversions[$event]) && preg_match('#^AW-(\d+)/(.+)$#', $conversions[$event]['send_to'], $m) === 1) {
                $wanted[] = [
                    'name' => self::PREFIX.'Ads · '.$meta['label'], 'type' => 'awct', 'firingTriggerId' => [$triggerIds[$event]],
                    'parameter' => [$this->tpl('conversionId', $m[1]), $this->tpl('conversionLabel', $m[2]), ['type' => 'boolean', 'key' => 'enableConversionLinker', 'value' => 'true']],
                ];
            }
        }
        foreach (array_filter($wanted) as $tag) {
            if (in_array($tag['name'], $names, true)) {
                $log['skipped'][] = 'GTM etiket '.$tag['name'];

                continue;
            }
            $this->ok($this->write('post', $ws.'/tags', $tag), 'GTM etiket');
            $log['created'][] = 'GTM etiket '.$tag['name'];
            $changed = true;
        }

        return $changed;
    }

    /** @return array<string, array<string, mixed>> */
    private function triggerDefinitions(): array
    {
        $click = fn (string $name, array $filter): array => [
            'name' => $name, 'type' => 'linkClick', 'filter' => [$filter],
            'waitForTags' => ['type' => 'boolean', 'value' => 'false'], 'checkValidation' => ['type' => 'boolean', 'value' => 'false'],
            'autoEventFilter' => [['type' => 'matchRegex', 'parameter' => [$this->tpl('arg0', '{{Page URL}}'), $this->tpl('arg1', '.*')]]],
        ];

        return [
            'phone_click' => $click(self::PREFIX.'Telefon tıklaması', ['type' => 'startsWith', 'parameter' => [$this->tpl('arg0', '{{Click URL}}'), $this->tpl('arg1', 'tel:')]]),
            'whatsapp_click' => $click(self::PREFIX.'WhatsApp tıklaması', ['type' => 'matchRegex', 'parameter' => [
                $this->tpl('arg0', '{{Click URL}}'), $this->tpl('arg1', '(wa\.me/|api\.whatsapp\.com/|web\.whatsapp\.com/|^whatsapp:)'), ['type' => 'boolean', 'key' => 'ignore_case', 'value' => 'true'],
            ]]),
            'generate_lead' => [
                'name' => self::PREFIX.'Form gönderimi', 'type' => 'customEvent',
                'customEventFilter' => [['type' => 'equals', 'parameter' => [$this->tpl('arg0', '{{_event}}'), $this->tpl('arg1', 'moxdop_form_gonderildi')]]],
            ],
        ];
    }

    /** One dataLayer event for a successful form, whatever form plugin the site uses. */
    private function formListener(): string
    {
        return <<<'HTML'
<script>
(function () {
  if (window.__moxdopForms) return; window.__moxdopForms = true;
  var sent = function (kind) { window.dataLayer = window.dataLayer || []; window.dataLayer.push({event: 'moxdop_form_gonderildi', form_type: kind}); };
  document.addEventListener('wpcf7mailsent', function () { sent('cf7'); });
  document.addEventListener('wpformsAjaxSubmitSuccess', function () { sent('wpforms'); });
  document.addEventListener('fluentform_submission_success', function () { sent('fluentform'); });
  if (window.jQuery) {
    jQuery(document).on('submit_success', function () { sent('elementor'); });
    jQuery(document).on('wpformsAjaxSubmitSuccess', function () { sent('wpforms'); });
    jQuery(document).on('fluentform_submission_success', function () { sent('fluentform'); });
    jQuery(document).on('gform_confirmation_loaded', function () { sent('gravity'); });
  }
})();
</script>
HTML;
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $log
     * @return array<string, string>
     */
    private function container(array $options, string $host, string $url, array &$log): array
    {
        $account = preg_replace('/\D+/', '', (string) ($options['gtm_account'] ?? '')) ?: null;
        $containerId = preg_replace('/\D+/', '', (string) ($options['container_id'] ?? '')) ?: null;
        $onSite = $this->siteTags($url)['gtm'] ?? [];
        $accounts = $account !== null ? [['accountId' => $account]] : $this->gtmAccounts();
        foreach ($accounts as $a) {
            foreach ($this->gtmContainers((string) $a['accountId']) as $c) {
                $match = $containerId !== null ? $c['containerId'] === $containerId
                    : (in_array($c['publicId'] ?? '', $onSite, true) || ($c['name'] ?? '') === $host || in_array($host, (array) ($c['domainName'] ?? []), true));
                if ($match) {
                    $log['skipped'][] = 'GTM kapsayıcı '.$c['publicId'].' (var olan kullanıldı)';

                    return ['accountId' => (string) $c['accountId'], 'containerId' => (string) $c['containerId'], 'publicId' => (string) $c['publicId']];
                }
            }
        }
        if ($containerId !== null) {
            throw new RuntimeException('GTM kapsayıcısı '.$containerId.' bulunamadı.');
        }
        if ($onSite !== []) {
            throw new RuntimeException('Sitede bu bağlantının görmediği bir GTM kapsayıcısı var ('.implode(', ', $onSite).'). O hesaba erişim gerekir ya da container_id ver.');
        }
        if ($account === null) {
            throw new RuntimeException('Yeni kapsayıcı için gtm_account ver (action=accounts).');
        }
        $created = $this->ok($this->write('post', self::GTM.'accounts/'.$account.'/containers', ['name' => $host, 'usageContext' => ['web'], 'domainName' => [$host]]), 'GTM kapsayıcı');
        $log['created'][] = 'GTM kapsayıcı '.$created['publicId'];
        Cache::forget($this->gtmCacheKey('containers:'.$account));

        return ['accountId' => (string) $created['accountId'], 'containerId' => (string) $created['containerId'], 'publicId' => (string) $created['publicId']];
    }

    /**
     * GTM, GA4 and Ads ids found in the site's home page HTML.
     *
     * @return array{gtm: list<string>, ga4: list<string>, ads: list<string>, error?: string}
     */
    public function siteTags(string $url): array
    {
        try {
            $html = (string) Http::timeout(20)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; MoxDOP olcum kontrolu)'])->get($url)->body();
        } catch (Throwable $e) {
            return ['gtm' => [], 'ga4' => [], 'ads' => [], 'error' => 'Site açılmadı: '.$e->getMessage()];
        }
        $find = fn (string $pattern): array => preg_match_all($pattern, $html, $m) ? array_values(array_unique($m[0])) : [];

        return ['gtm' => $find('/GTM-[A-Z0-9]{4,10}/'), 'ga4' => $find('/\bG-[A-Z0-9]{6,12}\b/'), 'ads' => $find('/\bAW-\d{6,12}\b/')];
    }

    /**
     * The brand's bound GA4 property, Search Console site and Google Ads account (null each when none). With a site id
     * (a brand with a second website, yakup 2026-12-08: izmirdeperde.com next to deccoperde.com.tr) GA4 and Search
     * Console come only from that website's own bindings; the Google Ads account stays the brand's.
     *
     * @return array{ga4: ?string, search_console: ?string, google_ads: ?array{customer_id: string, login_customer_id: string}}
     */
    public function bindings(Brand $brand, ?int $siteId = null): array
    {
        $rows = DB::table('core_asset_bindings as b')
            ->join('digital_assets as a', 'a.id', '=', 'b.digital_asset_id')
            ->join('core_external_resources as r', 'r.id', '=', 'b.external_resource_id')
            ->where('a.brand_id', $brand->id)->where('b.status', 'active')
            ->whereIn('b.capability', ['ga4', 'search_console', 'google_ads'])
            ->orderBy('b.id')->get(['b.capability', 'r.external_id', 'r.metadata', 'a.id as asset_id']);
        // An old Google Ads account (marked by the operator, or the silent copy of a working one) is used only when the
        // brand has no other: OPC's and Burcu Kısa's setup looked at the dead account and reported a permission error.
        $old = fn (object $row): bool => $row->capability === 'google_ads'
            && (AssetIntent::quiet((int) $row->asset_id) || SupersededAdAccounts::isSuperseded((int) $row->asset_id));
        $rows = $rows->reject($old)->concat($rows->filter($old))->values();
        $out = ['ga4' => null, 'search_console' => null, 'google_ads' => null];
        foreach ($rows as $row) {
            if ($out[$row->capability] !== null) {
                continue;
            }
            if ($siteId !== null && $row->capability !== 'google_ads' && (int) $row->asset_id !== $siteId) {
                continue;
            }
            if ($row->capability === 'google_ads') {
                $meta = is_string($row->metadata) ? (array) json_decode($row->metadata, true) : (array) $row->metadata;
                $customer = preg_replace('/\D+/', '', (string) $row->external_id) ?: '';
                $login = preg_replace('/\D+/', '', (string) ($meta['login_customer_id'] ?? $meta['manager_customer_id'] ?? $customer)) ?: $customer;
                $out['google_ads'] = $customer !== '' ? ['customer_id' => $customer, 'login_customer_id' => $login] : null;
            } else {
                $out[$row->capability] = (string) $row->external_id;
            }
        }

        return $out;
    }

    public function website(Brand $brand, ?int $siteId = null): ?DigitalAsset
    {
        if ($siteId !== null) {
            return DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')->whereKey($siteId)->first()
                ?? throw new RuntimeException('Site '.$siteId.' bu markanın web sitesi değil (list-sites).');
        }

        return DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')
            ->where(fn ($q) => $q->whereNotNull('primary_url')->orWhereNotNull('domain'))->orderBy('id')->first();
    }

    public function siteUrl(DigitalAsset $site): string
    {
        $base = trim((string) ($site->primary_url ?: $site->domain));
        if (! preg_match('~^https?://~i', $base)) {
            $base = 'https://'.$base;
        }
        $host = (string) parse_url($base, PHP_URL_HOST);

        return 'https://'.$host.'/';
    }

    private function sameHost(string $uri, string $host): bool
    {
        $other = strtolower((string) parse_url(preg_match('~^https?://~i', $uri) ? $uri : 'https://'.$uri, PHP_URL_HOST));
        $strip = fn (string $h): string => preg_replace('/^www\./', '', strtolower($h)) ?? $h;

        return $other !== '' && $strip($other) === $strip($host);
    }

    /**
     * The property an earlier run already opened for this site in the account (yakup 2026-12-08, Ali Akbulut: a run
     * paused by the Tag Manager quota was repeated, the brand had no GA4 binding yet, and a second empty property was
     * created). A property named after the host (the name every run gives it) is reused instead of a new one.
     */
    private function propertyForHost(string $account, string $host): ?string
    {
        $properties = $this->list(self::GA.'properties', 'properties', ['filter' => 'parent:'.$account, 'pageSize' => 200]);
        $strip = fn (string $h): string => preg_replace('/^www\./', '', strtolower(trim($h))) ?? $h;
        foreach ($properties as $p) {
            if ($strip((string) ($p['displayName'] ?? '')) === $strip($host)) {
                return $this->propertyId((string) ($p['name'] ?? '')) ?: null;
            }
        }

        return null;
    }

    private function propertyId(string $property): string
    {
        return preg_replace('/\D+/', '', $property) ?? '';
    }

    /** @return array{type: string, key: string, value: string} */
    private function tpl(string $key, string $value): array
    {
        return ['type' => 'template', 'key' => $key, 'value' => $value];
    }

    private function integration(): CoreIntegration
    {
        return $this->measurement->integration() ?? throw new RuntimeException('Google bağlı değil.');
    }

    /** @param array<string, mixed> $body */
    private function write(string $method, string $url, array $body = []): Response
    {
        return $this->paced($url, fn (): Response => $this->google->writeMeasurement($this->integration(), $method, $url, $body));
    }

    /** Stops the run (GtmQuotaPause) when waiting $seconds more would pass the call's time budget. */
    private function withinBudget(float $seconds): void
    {
        if ($this->deadline !== null && now()->getTimestampMs() / 1000 + $seconds > $this->deadline) {
            throw new GtmQuotaPause('Tag Manager kotası (dakikada ~15 sorgu) bu çağrının süresini doldurdu; yapılanlar kaldı, okunan listeler saklandı. 1 dakika sonra aynı çağrıyı tekrarla, kaldığı yerden sürer.');
        }
    }

    /** @return list<array<string, mixed>> the Tag Manager accounts (kept for a while) */
    private function gtmAccounts(): array
    {
        return $this->gtmCached('accounts', fn (): array => $this->list(self::GTM.'accounts', 'account'));
    }

    /** @return list<array<string, mixed>> one account's containers (kept for a while) */
    private function gtmContainers(string $account): array
    {
        return $this->gtmCached('containers:'.$account, fn (): array => $this->list(self::GTM.'accounts/'.$account.'/containers', 'container'));
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $read
     * @return list<array<string, mixed>>
     */
    private function gtmCached(string $key, callable $read): array
    {
        $key = $this->gtmCacheKey($key);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $items = $read();
        Cache::put($key, $items, now()->addMinutes(self::GTM_LIST_CACHE_MINUTES));

        return $items;
    }

    private function gtmCacheKey(string $key): string
    {
        return 'measurement:gtm:'.$this->integration()->id.':'.$key;
    }

    /**
     * Runs a Google call; a Tag Manager call waits its turn under the per-minute quota, and a 429 pauses the run.
     *
     * @param  callable(): Response  $call
     */
    private function paced(string $url, callable $call): Response
    {
        if (! str_starts_with($url, self::GTM)) {
            return $call();
        }
        $key = 'measurement:gtm-next-call:'.$this->integration()->id;
        $wait = (int) Cache::get($key, 0) - now()->getTimestampMs();
        $this->withinBudget($wait / 1000);
        if ($wait > 0) {
            Sleep::for($wait)->milliseconds();
        }
        Cache::put($key, now()->getTimestampMs() + self::GTM_GAP_MS, now()->addMinutes(5));
        $response = $call();
        if ($response->status() === 429) {
            // The minute's quota is used up (also by another run): the window opens again within a minute, longer
            // than the call can wait, so the run pauses and the same call goes on from there.
            Cache::put($key, now()->getTimestampMs() + self::GTM_QUOTA_WAIT_SECONDS * 1000, now()->addMinutes(5));
            $this->withinBudget(self::GTM_QUOTA_WAIT_SECONDS);
        }

        return $response;
    }

    /**
     * Every page of a Google list call.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function list(string $url, string $key, array $query = []): array
    {
        $items = [];
        $token = null;
        for ($page = 0; $page < 20; $page++) {
            $response = $this->paced($url, fn (): Response => $this->google->get($this->integration(), $url, $query + ($token !== null ? ['pageToken' => $token] : [])));
            $json = $this->ok($response, 'Google okuma');
            foreach ((array) ($json[$key] ?? []) as $item) {
                $items[] = (array) $item;
            }
            $token = $json['nextPageToken'] ?? null;
            if (! is_string($token) || $token === '') {
                break;
            }
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function ok(Response $response, string $what): array
    {
        if (! $response->successful()) {
            throw new RuntimeException($what.': '.$this->error($response));
        }

        return (array) $response->json();
    }

    private function error(Response $response): string
    {
        $json = (array) $response->json();
        $message = (string) (data_get($json, 'error.details.0.errors.0.message') ?? data_get($json, 'error.message') ?? ('HTTP '.$response->status()));
        // A Google API not switched on in the Cloud project answers SERVICE_DISABLED with the page that switches it on.
        $activation = collect((array) data_get($json, 'error.details', []))->pluck('metadata.activationUrl')->filter()->first();

        return mb_substr($message, 0, 300).(is_string($activation) ? ' · API açma sayfası: '.$activation : '');
    }
}
