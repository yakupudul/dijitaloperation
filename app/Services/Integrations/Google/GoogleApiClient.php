<?php

namespace App\Services\Integrations\Google;

use App\Exceptions\Integrations\GoogleAuthenticationException;
use App\Exceptions\Integrations\GoogleAuthorizationException;
use App\Models\CoreIntegration;
use App\Support\Integrations\Google\GoogleOAuthConfig;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Google HTTP client. Access tokens resolve through GoogleCredentialBroker.
 */
class GoogleApiClient
{
    public function __construct(
        private readonly GoogleCredentialBroker $broker,
        private readonly GoogleOAuthService $oauth,
        private readonly GoogleCredentialResolver $credentials,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(CoreIntegration $integration, string $url, array $query = [], ?string $capability = null): Response
    {
        return $this->request($integration, 'get', $url, $query, $capability);
    }

    /**
     * Authenticated JSON POST for Google REST APIs (Search Console, GA4 Data API, etc.).
     * Read-only collectors only — never use for mutate endpoints.
     *
     * @param  array<string, mixed>  $body
     */
    public function post(CoreIntegration $integration, string $url, array $body = [], ?string $capability = null): Response
    {
        return $this->request($integration, 'post', $url, $body, $capability);
    }

    /**
     * @param  ?string  $loginCustomerId  Manager account ID for login-customer-id header (digits only).
     */
    public function getAds(
        CoreIntegration $integration,
        string $path,
        ?string $loginCustomerId = null,
        ?string $capability = 'google_ads',
    ): Response {
        return $this->adsRequest($integration, 'get', $path, [], $loginCustomerId, $capability);
    }

    /**
     * Read-only Google Ads GAQL search (googleAds:search).
     *
     * @param  ?string  $loginCustomerId  Manager account ID for login-customer-id header (digits only).
     * @param  ?string  $pageToken  Opaque pagination token from a previous search response.
     */
    public function searchAds(
        CoreIntegration $integration,
        string $customerId,
        string $query,
        ?string $loginCustomerId = null,
        ?string $pageToken = null,
        ?string $capability = 'google_ads',
    ): Response {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        if ($customerId === '') {
            throw new RuntimeException('Google Ads customer ID is missing.');
        }

        $body = ['query' => $query];
        if (is_string($pageToken) && $pageToken !== '') {
            $body['pageToken'] = $pageToken;
        }

        return $this->adsRequest(
            $integration,
            'post',
            'customers/'.$customerId.'/googleAds:search',
            $body,
            $loginCustomerId ?? $customerId,
            $capability,
        );
    }

    /**
     * The only Google Ads write MoxDOP performs (ADR-064): shared negative keyword list maintenance through
     * sharedSets / sharedCriteria / campaignSharedSets :mutate. Callers are restricted to
     * GoogleAdsNegativeListWriter; nothing else in the product may call this.
     *
     * @param  array<string, mixed>  $body
     */
    public function mutateAds(
        CoreIntegration $integration,
        string $customerId,
        string $service,
        array $body,
        ?string $loginCustomerId = null,
    ): Response {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        if ($customerId === '' || ! in_array($service, ['sharedSets', 'sharedCriteria', 'campaignSharedSets'], true)) {
            throw new RuntimeException('Google Ads mutate target is not allowed.');
        }

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.'/'.$service.':mutate', $body, $loginCustomerId ?? $customerId);
    }

    /**
     * ADR-081: Admin-approved Google Ads setting changes, each an `update` of exactly one allowed field (no create, no
     * remove): campaign Search Partners / Display network and location option, campaign budget amount, keyword status,
     * account auto-tagging. Callers are restricted to GoogleAdsChangeWriter.
     *
     * @param  array<string, mixed>  $body
     */
    public function mutateAdsSettings(CoreIntegration $integration, string $customerId, string $service, array $body, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $allowed = self::ADS_SETTING_FIELDS[$service] ?? null;
        $operations = $service === 'customers' ? [(array) ($body['operation'] ?? [])] : (array) ($body['operations'] ?? []);
        $valid = $customerId !== '' && $allowed !== null && $operations !== [] && count($operations) <= 50;
        foreach ($operations as $operation) {
            $operation = (array) $operation;
            $mask = (string) ($operation['updateMask'] ?? '');
            $valid = $valid && array_keys($operation) === ['update', 'updateMask'] && in_array($mask, $allowed, true)
                && str_starts_with((string) data_get($operation, 'update.resourceName', ''), 'customers/'.$customerId);
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads setting change is not allowed.');
        }
        $path = $service === 'customers' ? 'customers/'.$customerId.':mutate' : 'customers/'.$customerId.'/'.$service.':mutate';

        return $this->adsRequest($integration, 'post', $path, $body, $loginCustomerId ?? $customerId);
    }

    /**
     * Ölçüm kurulumu (yakup 2026-11-13): the only GA4 Admin, Tag Manager, Search Console and Site Verification writes
     * MoxDOP performs, all of them create / publish steps (nothing is deleted or overwritten): a GA4 property, its web
     * stream, key events, Google Ads link and data retention; a GTM container, its built-in variables, triggers, tags,
     * a version and its publication; a Search Console site; a site verification by the Tag Manager or Analytics
     * method. Callers are restricted to App\Services\Measurement\MeasurementSetup.
     *
     * @param  array<string, mixed>  $body
     */
    public function writeMeasurement(CoreIntegration $integration, string $method, string $url, array $body = []): Response
    {
        if (! self::measurementWriteAllowed($method, $url)) {
            throw new RuntimeException('Ölçüm kurulumu yazması izinli değil: '.$method.' '.$url);
        }

        return $this->request($integration, $method, $url, $body);
    }

    public static function measurementWriteAllowed(string $method, string $url): bool
    {
        $ga = '#^https://analyticsadmin\.googleapis\.com/v1beta/';
        $gtm = '#^https://tagmanager\.googleapis\.com/tagmanager/v2/accounts/\d+/containers';

        return match ($method) {
            'post' => preg_match($ga.'properties$#', $url) === 1
                || preg_match($ga.'properties/\d+/(dataStreams|keyEvents|googleAdsLinks)$#', $url) === 1
                || preg_match($gtm.'$#', $url) === 1
                || preg_match($gtm.'/\d+/workspaces/\d+/(tags|triggers|variables)$#', $url) === 1
                || preg_match($gtm.'/\d+/workspaces/\d+/built_in_variables\?type=[a-zA-Z]+(&type=[a-zA-Z]+)*$#', $url) === 1
                || preg_match($gtm.'/\d+/workspaces/\d+:create_version$#', $url) === 1
                || preg_match($gtm.'/\d+/versions/\d+:publish$#', $url) === 1
                || preg_match('#^https://www\.googleapis\.com/siteVerification/v1/webResource\?verificationMethod=(TAG_MANAGER|ANALYTICS)$#', $url) === 1,
            'patch' => preg_match($ga.'properties/\d+/dataRetentionSettings\?updateMask=eventDataRetention$#', $url) === 1,
            'put' => preg_match('#^https://www\.googleapis\.com/webmasters/v3/sites/[^/?]+$#', $url) === 1,
            default => false,
        };
    }

    /**
     * Ölçüm onarımı (yakup 2026-11-15, OPC Klinik): the only GTM tag update MoxDOP performs. A Google Ads conversion tag
     * (awct) whose Conversion ID was typed with the "AW-" prefix sends its hits to /pagead/conversion/AW-…/ and Google
     * Ads never counts them; this rewrites that one field to the bare number. The body must be an awct tag whose
     * conversionId is digits only or a {{variable}} the caller checked holds digits. Callers are restricted to App\Services\Measurement\MeasurementSetup.
     *
     * @param  array<string, mixed>  $tag  the whole tag as read, with only conversionId corrected
     */
    public function updateGtmConversionTag(CoreIntegration $integration, string $url, array $tag): Response
    {
        $conversionId = collect((array) ($tag['parameter'] ?? []))->firstWhere('key', 'conversionId')['value'] ?? null;
        $valid = preg_match('#^https://tagmanager\.googleapis\.com/tagmanager/v2/accounts/\d+/containers/\d+/workspaces/\d+/tags/\d+$#', $url) === 1
            && ($tag['type'] ?? null) === 'awct'
            && is_string($conversionId) && preg_match('/^(\d+|\{\{[^{}]+\}\})$/', $conversionId) === 1;
        if (! $valid) {
            throw new RuntimeException('GTM etiket güncellemesi izinli değil: '.$url);
        }

        return $this->request($integration, 'put', $url, $tag);
    }

    /**
     * Ölçüm kurulumu (yakup 2026-11-13: Google Ads writes are allowed for conversion setup only): creates WEBPAGE
     * conversion actions through conversionActions:mutate. Only `create` operations; nothing is updated or removed, so a
     * working conversion is never touched. Callers are restricted to App\Services\Measurement\MeasurementSetup.
     *
     * @param  list<array<string, mixed>>  $actions  ConversionAction objects to create
     */
    public function createAdsConversionActions(CoreIntegration $integration, string $customerId, array $actions, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $valid = $customerId !== '' && $actions !== [] && count($actions) <= 10;
        foreach ($actions as $action) {
            $valid = $valid && is_array($action) && ($action['type'] ?? null) === 'WEBPAGE' && ! isset($action['resourceName']);
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads dönüşüm oluşturma isteği izinli değil.');
        }
        $operations = array_map(fn (array $action): array => ['create' => $action], $actions);

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.'/conversionActions:mutate', ['operations' => $operations], $loginCustomerId ?? $customerId);
    }

    /**
     * Reklama geri bildirim: creates UPLOAD_CLICKS conversion actions (ölçüm kurulumu). Only `create`, always secondary,
     * so nothing that works is touched and bidding does not change. Callers: App\Services\Marketing\AdFeedback.
     *
     * @param  list<array<string, mixed>>  $actions
     */
    public function createAdsUploadConversionActions(CoreIntegration $integration, string $customerId, array $actions, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $valid = $customerId !== '' && $actions !== [] && count($actions) <= 4;
        foreach ($actions as $action) {
            $valid = $valid && is_array($action) && ($action['type'] ?? null) === 'UPLOAD_CLICKS' && ($action['primaryForGoal'] ?? null) === false && ! isset($action['resourceName']);
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads dönüşüm oluşturma isteği izinli değil.');
        }

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.'/conversionActions:mutate', ['operations' => array_map(fn (array $action): array => ['create' => $action], $actions)], $loginCustomerId ?? $customerId);
    }

    /**
     * Uploads offline click conversions (a click id, a conversion action of this customer, a time). Partial failure is
     * on, so one bad click does not stop the rest.
     *
     * @param  list<array{gclid: string, conversionAction: string, conversionDateTime: string}>  $conversions
     */
    public function uploadAdsClickConversions(CoreIntegration $integration, string $customerId, array $conversions, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $valid = $customerId !== '' && $conversions !== [] && count($conversions) <= 2000;
        foreach ($conversions as $row) {
            $valid = $valid && is_array($row) && array_keys($row) === ['gclid', 'conversionAction', 'conversionDateTime']
                && preg_match('~^customers/'.$customerId.'/conversionActions/\d+$~', (string) $row['conversionAction']) === 1;
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads dönüşüm yükleme isteği izinli değil.');
        }

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.':uploadClickConversions', ['conversions' => array_values($conversions), 'partialFailure' => true], $loginCustomerId ?? $customerId);
    }

    /**
     * Sets primary_for_goal of existing conversion actions, and only that field (ölçüm kurulumu, yakup 2026-11-13 / 17:
     * conversion setup is the one Google Ads write allowed). Resource names must be conversion actions of this customer.
     *
     * @param  list<string>  $resourceNames
     */
    public function setAdsConversionPrimary(CoreIntegration $integration, string $customerId, array $resourceNames, bool $primary, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $valid = $customerId !== '' && $resourceNames !== [] && count($resourceNames) <= 20;
        foreach ($resourceNames as $name) {
            $valid = $valid && is_string($name) && preg_match('~^customers/'.$customerId.'/conversionActions/\d+$~', $name) === 1;
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads dönüşüm ayarı isteği izinli değil.');
        }
        $operations = array_map(fn (string $name): array => ['update' => ['resourceName' => $name, 'primaryForGoal' => $primary], 'updateMask' => 'primary_for_goal'], array_values($resourceNames));

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.'/conversionActions:mutate', ['operations' => $operations], $loginCustomerId ?? $customerId);
    }

    /**
     * Whether a conversion goal (category + origin) of the account is used for bidding. The only way to take Google's
     * own actions (Yerel işlemler, Akıllı kampanya) out of bidding: their primary_for_goal cannot be written. Only the
     * `biddable` field, only this customer's goals.
     *
     * @param  list<array{category: string, origin: string}>  $goals
     */
    public function setAdsGoalBiddable(CoreIntegration $integration, string $customerId, array $goals, bool $biddable, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        $valid = $customerId !== '' && $goals !== [] && count($goals) <= 10;
        foreach ($goals as $goal) {
            $valid = $valid && preg_match('/^[A-Z_]{2,40}$/', (string) ($goal['category'] ?? '')) === 1 && preg_match('/^[A-Z_]{2,40}$/', (string) ($goal['origin'] ?? '')) === 1;
        }
        if (! $valid) {
            throw new RuntimeException('Google Ads dönüşüm hedefi isteği izinli değil.');
        }
        $operations = array_map(fn (array $goal): array => ['update' => ['resourceName' => 'customers/'.$customerId.'/customerConversionGoals/'.$goal['category'].'~'.$goal['origin'], 'biddable' => $biddable], 'updateMask' => 'biddable'], array_values($goals));

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.'/customerConversionGoals:mutate', ['operations' => $operations], $loginCustomerId ?? $customerId);
    }

    /** ADR-081: the only fields a setting change may update, per service. */
    public const array ADS_SETTING_FIELDS = [
        'campaigns' => ['network_settings.target_search_network', 'network_settings.target_content_network', 'geo_target_type_setting.positive_geo_target_type'],
        'campaignBudgets' => ['amount_micros'],
        'adGroupCriteria' => ['status'],
        'customers' => ['auto_tagging_enabled'],
    ];

    /**
     * Read-only Anahtar Kelime Planlayıcı (KeywordPlanIdeaService.GenerateKeywordIdeas): search ideas and their average
     * monthly searches for seed words. Plans and reads only; nothing is created in the account.
     *
     * @param  array<string, mixed>  $body
     */
    public function keywordIdeas(CoreIntegration $integration, string $customerId, array $body, ?string $loginCustomerId = null): Response
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        if ($customerId === '') {
            throw new RuntimeException('Google Ads customer ID is missing.');
        }

        return $this->adsRequest($integration, 'post', 'customers/'.$customerId.':generateKeywordIdeas', $body, $loginCustomerId ?? $customerId, 'google_ads', 60);
    }

    /**
     * Read-only Google Ads GAQL SearchStream (googleAds:searchStream).
     * Official REST returns the full result in one streamed response (no pageToken).
     * Callers must process rows in bounded application batches — do not treat this
     * as permission to hold unbounded normalized state in memory.
     *
     * @see https://developers.google.com/google-ads/api/rest/common/search
     */
    public function searchStreamAds(
        CoreIntegration $integration,
        string $customerId,
        string $query,
        ?string $loginCustomerId = null,
        ?string $capability = 'google_ads',
        ?int $timeoutSeconds = null,
    ): Response {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';
        if ($customerId === '') {
            throw new RuntimeException('Google Ads customer ID is missing.');
        }

        return $this->adsRequest(
            $integration,
            'post',
            'customers/'.$customerId.'/googleAds:searchStream',
            ['query' => $query],
            $loginCustomerId ?? $customerId,
            $capability,
            $timeoutSeconds,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function adsRequest(
        CoreIntegration $integration,
        string $method,
        string $path,
        array $body = [],
        ?string $loginCustomerId = null,
        ?string $capability = 'google_ads',
        ?int $timeoutSeconds = null,
    ): Response {
        $developerToken = $this->broker->adsDeveloperToken($integration)
            ?? $this->credentials->developerToken($integration);
        if ($developerToken === null) {
            throw new RuntimeException('Google Ads developer token is missing.');
        }

        $url = GoogleOAuthConfig::adsApiUrl($path);
        $token = $this->resolveAccessToken($integration, $capability);
        $timeout = $timeoutSeconds ?? 30;

        $headers = [
            'developer-token' => $developerToken,
            'Content-Type' => 'application/json',
        ];

        $login = $this->normalizeCustomerId($loginCustomerId);
        if ($login !== null) {
            $headers['login-customer-id'] = $login;
        }

        try {
            $pending = Http::withToken($token)->withHeaders($headers)->timeout($timeout)->acceptJson();

            /** @var Response $response */
            $response = $method === 'post'
                ? $pending->asJson()->post($url, $body)
                : $pending->get($url);
        } catch (GoogleAuthenticationException|GoogleAuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Google Ads API network failure', [
                'integration_id' => $integration->id,
                'exception' => $e::class,
            ]);

            throw new RuntimeException('Google Ads API network failure.');
        }

        if ($response->status() === 401) {
            $refreshed = $this->oauth->refreshAccessToken($integration, force: true);
            if ($refreshed !== null) {
                $pending = Http::withToken($refreshed)->withHeaders($headers)->timeout($timeout)->acceptJson();
                $response = $method === 'post'
                    ? $pending->asJson()->post($url, $body)
                    : $pending->get($url);
            }
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload  Query for GET, JSON body for POST.
     */
    private function request(
        CoreIntegration $integration,
        string $method,
        string $url,
        array $payload = [],
        ?string $capability = null,
    ): Response {
        $token = $this->resolveAccessToken($integration, $capability);

        try {
            /** @var PendingRequest $pending */
            $pending = Http::withToken($token)->timeout(45)->acceptJson();

            /** @var Response $response */
            $response = $this->send($pending, $method, $url, $payload);
        } catch (GoogleAuthenticationException|GoogleAuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Google API network failure', [
                'integration_id' => $integration->id,
                'exception' => $e::class,
            ]);

            throw new RuntimeException('Google API network failure.');
        }

        if ($response->status() === 401) {
            $refreshed = $this->oauth->refreshAccessToken($integration, force: true);
            if ($refreshed !== null) {
                $pending = Http::withToken($refreshed)->timeout(45)->acceptJson();
                $response = $this->send($pending, $method, $url, $payload);
            }
        }

        return $response;
    }

    /** @param array<string, mixed> $payload */
    private function send(PendingRequest $pending, string $method, string $url, array $payload): Response
    {
        return match ($method) {
            // An empty array would be sent as "[]", which Google refuses ("Root element must be a message").
            'post' => $payload === [] ? $pending->withBody('{}', 'application/json')->post($url) : $pending->asJson()->post($url, $payload),
            'put' => $pending->asJson()->put($url, $payload),
            'patch' => $pending->asJson()->patch($url, $payload),
            'delete' => $pending->delete($url),
            // A query option replaces the URL's own query string (Guzzle), so a URL that carries it is sent as is.
            default => $payload === [] ? $pending->get($url) : $pending->get($url, $payload),
        };
    }

    /**
     * The only Business Profile writes MoxDOP performs — ADR-073: reply to a review (PUT / DELETE …/reviews/{id}/reply)
     * and a local post (POST / DELETE …/localPosts); ADR-077: the location's categories or service items (PATCH
     * v1/locations/{id}?updateMask=categories|serviceItems); ADR-079: the description, special hours and website link
     * (PATCH …?updateMask=profile.description|specialHours|websiteUri) and photos (POST / DELETE …/media); ADR-080:
     * regular hours, phone and primary category (PATCH …?updateMask=regularHours|phoneNumbers|categories), attributes
     * (PATCH v1/locations/{id}/attributes?attributeMask=attributes/…), the appointment link (POST / DELETE
     * mybusinessplaceactions v1/locations/{id}/placeActionLinks) and videos (…/media). Callers are restricted to GbpWriter.
     *
     * @param  array<string, mixed>  $body
     */
    public function writeBusinessProfile(CoreIntegration $integration, string $method, string $url, array $body = []): Response
    {
        $allowed = $method === 'patch'
            ? preg_match('#^https://mybusinessbusinessinformation\.googleapis\.com/v1/locations/[^/?]+\?updateMask=(categories|serviceItems|profile\.description|specialHours|websiteUri|regularHours|phoneNumbers)$#', $url) === 1
                || preg_match('#^https://mybusinessbusinessinformation\.googleapis\.com/v1/locations/[^/?]+/attributes\?attributeMask=attributes/[a-z0-9_]+(,attributes/[a-z0-9_]+)*$#', $url) === 1
            : (in_array($method, ['put', 'post', 'delete'], true)
                && preg_match('#^https://mybusiness\.googleapis\.com/v4/accounts/[^/]+/locations/[^/]+/(reviews/[^/]+/reply|localPosts(/[^/]+)?|media(/[^/]+)?)$#', $url) === 1)
                || ($method === 'post' && preg_match('#^https://mybusinessplaceactions\.googleapis\.com/v1/locations/[^/?]+/placeActionLinks$#', $url) === 1)
                || ($method === 'delete' && preg_match('#^https://mybusinessplaceactions\.googleapis\.com/v1/locations/[^/?]+/placeActionLinks/[^/?]+$#', $url) === 1);
        if (! $allowed) {
            throw new RuntimeException('Business Profile write target is not allowed.');
        }

        return $this->request($integration, $method, $url, $body, 'google_business_profile');
    }

    private function resolveAccessToken(CoreIntegration $integration, ?string $capability): string
    {
        try {
            return $this->broker->accessTokenFor($integration, $capability);
        } catch (GoogleAuthorizationException $e) {
            throw $e;
        } catch (GoogleAuthenticationException $e) {
            throw $e;
        }
    }

    private function normalizeCustomerId(?string $customerId): ?string
    {
        if ($customerId === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $customerId) ?? '';

        return $digits !== '' ? $digits : null;
    }
}
