<?php

namespace App\Services\Integrations\WordPress;

use App\Models\CoreConnection;
use App\Services\Collection\Providers\Website\WebsiteCrawlState;
use App\Support\Integrations\WordPress\WordPressConnectorCanonicalJson;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use MoxDop\Website\Discovery\PublicHttpFetcher;
use MoxDop\Website\Discovery\PublicUrlSafety;
use RuntimeException;
use Throwable;

final class WordPressConnectorClient
{
    public const string HEADER_CLIENT = 'X-MoxDOP-Client';

    public const string HEADER_TIMESTAMP = 'X-MoxDOP-Timestamp';

    public const string HEADER_NONCE = 'X-MoxDOP-Nonce';

    public const string HEADER_SIGNATURE = 'X-MoxDOP-Signature';

    public function __construct(
        private readonly WordPressConnectorCanonicalJson $json = new WordPressConnectorCanonicalJson,
        private readonly PublicUrlSafety $urlSafety = new PublicUrlSafety,
    ) {}

    /** Refuses private, loopback and non-http(s) targets before MoxDOP fetches a site URL. */
    public function assertSafePublicUrl(string $url): void
    {
        $this->urlSafety->assertSafePublicHttpUrl($url);
    }

    /** @return array<string, mixed> */
    public function status(CoreConnection $connection): array
    {
        $data = $this->get($connection, 'status_url', '/moxdop/v1/status');
        DB::transaction(function () use ($connection, $data): void {
            $current = CoreConnection::query()->with('credential')->lockForUpdate()->findOrFail($connection->id);
            if (! $current->enabled || data_get($current->config, 'pairing_state') !== 'paired'
                || data_get($current->credential?->encrypted_payload, 'client_id') !== data_get($connection->credential?->encrypted_payload, 'client_id')) {
                return;
            }
            app(WordPressEventReconciliation::class)->initialize($current);
            $version = $data['plugin_version'] ?? null;
            if (is_string($version) && preg_match('/^\d+\.\d+\.\d+(?:[-+][a-zA-Z0-9.-]+)?$/', $version) && strlen($version) <= 32) {
                $current->update(['config' => array_merge($current->config ?? [], ['plugin_version' => $version])]);
                DB::table('website_connector_delivery')->where('connection_id', $current->id)->update(['plugin_version' => $version]);
            }
            // Signed capability list (drafts, fixes, indexnow, …): the IndexNow standard reads it.
            $capabilities = $data['capabilities'] ?? null;
            if (is_array($capabilities)) {
                $known = array_values(array_filter($capabilities, fn ($value): bool => is_string($value) && preg_match('/^[a-z_]{2,32}$/', $value) === 1));
                $current->update(['config' => array_merge($current->config ?? [], ['capabilities' => array_slice($known, 0, 30)])]);
            }
            // 1.37.0: the switched-on parts of the speed recipe ("Hız turu").
            $speed = data_get($data, 'speed.parts');
            if (is_array($speed)) {
                $parts = array_values(array_filter($speed, fn ($value): bool => is_string($value) && preg_match('/^[a-z_]{2,32}$/', $value) === 1));
                $current->update(['config' => array_merge($current->config ?? [], ['speed_parts' => array_slice($parts, 0, 20)])]);
            }
            // 1.6.0: the site's page-cache plugin and whether the connector can read its cache files.
            $cache = $data['cache'] ?? null;
            if (is_array($cache)) {
                $pageCache = self::pageCacheSummary($cache);
                $current->update(['config' => array_merge($current->config ?? [], ['page_cache' => $pageCache])]);
                app(WebsiteCrawlState::class)->recordPageCache((int) $current->digital_asset_id, $pageCache);
            }
        });

        return $data;
    }

    /**
     * @param  array<string, mixed>  $cache
     * @return array{plugin: ?string, readable: bool, reason: ?string}
     */
    public static function pageCacheSummary(array $cache): array
    {
        $plugin = is_string($cache['plugin'] ?? null) && preg_match('/^[a-z0-9_]{2,40}$/', $cache['plugin']) === 1 ? $cache['plugin'] : null;
        $reason = is_string($cache['reason'] ?? null) && preg_match('/^[a-z0-9_]{2,40}$/', $cache['reason']) === 1 ? $cache['reason'] : null;

        return ['plugin' => $plugin, 'readable' => $plugin !== null && ($cache['readable'] ?? false) === true, 'reason' => $reason];
    }

    /**
     * 1.6.0: HTML the site's cache plugin already stored on disk for published public URLs (the site reads files,
     * never renders a page). Records: url, status (cached | not_cached | skipped_size), cache_plugin, file_mtime,
     * sha256 and html_gz_b64 (gzip + base64). One request at a time on the site (429 + Retry-After otherwise).
     *
     * @return array<string, mixed>
     */
    public function pageCache(CoreConnection $connection, int $page = 1, int $perPage = 25): array
    {
        return $this->get($connection, null, '/moxdop/v1/page-cache', [
            'page' => max(1, $page),
            'per_page' => min(50, max(1, $perPage)),
        ]);
    }

    /**
     * 1.7.0: the rendered content (no theme) of the given published posts, at most 50. Records: id, status
     * (content | not_public | skipped_size), url, type, builder, modified_at, sha256, bytes and html_gz_b64 (a small
     * HTML document: SEO title, description, canonical, language and the content). Posts the site had no time for
     * come back in pending_ids. One request at a time on the site (429 + Retry-After otherwise).
     *
     * @param  list<int>  $postIds
     * @return array<string, mixed>
     */
    public function contentExport(CoreConnection $connection, array $postIds): array
    {
        return $this->get($connection, null, '/moxdop/v1/content-export', [
            'ids' => implode(',', array_slice($postIds, 0, 50)),
        ], max(30, (int) config('moxdop-wordpress.content_export_timeout_seconds', 60)));
    }

    /**
     * One snapshot page. Content and media pages are small (default 25): the site renders every post's blocks and
     * reads its builder data for them, which is heavy on small shared hosts. Never more than 50 per page.
     *
     * @param  list<int>  $objectIds
     * @return array<string, mixed>
     */
    public function snapshot(CoreConnection $connection, string $section, int $page = 1, ?int $perPage = null, array $objectIds = []): array
    {
        $default = in_array($section, ['content', 'media'], true)
            ? (int) config('moxdop-wordpress.content_per_page', 25)
            : (int) config('moxdop-wordpress.per_page', 50);

        return $this->get($connection, 'snapshot_url', '/moxdop/v1/snapshot', [
            'section' => $section,
            ...($objectIds === [] ? [] : ['object_ids' => implode(',', $objectIds)]),
            'page' => max(1, $page),
            'per_page' => min(50, max(1, $perPage ?? $default)),
        ]);
    }

    /**
     * ADR-064 (2): create a WordPress draft through the connector (plugin ≥ 1.2.0). The plugin forces
     * post_status=draft; MoxDOP never publishes or edits existing content. ADR-076 (plugin ≥ 1.5.0) adds slug,
     * post_date (+ schedule, only when the site allows it), categories / tags by name, seo {title, description,
     * focus_keyword}, language (Polylang slug), translation_of (remote post id) and translation_key; older plugins
     * ignore them. Build it with WordPressDraftWriter::payload().
     *
     * @param  array{title: string, content_html: string, post_type: string, excerpt?: string, reference: string, slug?: string, post_date?: string, schedule?: bool, categories?: list<array{name: string, source?: string}>, tags?: list<array{name: string, source?: string}>, seo?: array<string, string>, language?: string, translation_of?: int, translation_key?: string}  $draft
     * @return array<string, mixed> post_id, edit_url, preview_url, status
     */
    public function createDraft(CoreConnection $connection, array $draft): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/drafts', $draft);
    }

    /** Move a MoxDOP-created draft to the trash; the plugin refuses published or foreign posts. */
    public function trashDraft(CoreConnection $connection, int $postId): array
    {
        return $this->write($connection, 'DELETE', '/moxdop/v1/drafts/'.$postId, null);
    }

    /**
     * 1.14.0: where the posts MoxDOP made stand now (status draft | future | publish | trash | missing, date_gmt,
     * modified_gmt, link, featured_media_id), at most 100.
     *
     * @param  list<int>  $postIds
     * @return list<array<string, mixed>>
     */
    public function postsStatus(CoreConnection $connection, array $postIds): array
    {
        $data = $this->get($connection, null, '/moxdop/v1/posts/status', ['ids' => implode(',', array_slice($postIds, 0, 100))]);

        return array_values(array_filter((array) ($data['posts'] ?? []), 'is_array'));
    }

    /**
     * 1.14.0: the admin-approved date of a post MoxDOP made (a draft dated or scheduled, a published post a past
     * date). The answer carries the post's new state and `previous` (its state before) for undo.
     *
     * @return array<string, mixed>
     */
    public function changePostDate(CoreConnection $connection, int $postId, string $dateIso, bool $schedule): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/posts/'.$postId.'/date', ['post_date' => $dateIso, 'schedule' => $schedule]);
    }

    /** Connector v2 (≥ 1.3.0): versions, pending updates, Site Health result and basics. */
    public function health(CoreConnection $connection): array
    {
        return $this->write($connection, 'GET', '/moxdop/v1/health', null);
    }

    /**
     * Connector v2: a single-use, 60-second login URL for the user the site admin allowed (403 when off).
     * From 1.22.0 the login opens `$target` (a relative wp-admin path); older plugins ignore it and open the dashboard.
     */
    public function loginLink(CoreConnection $connection, ?string $target = null): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/login-link', array_filter([
            'requested_at' => now()->toIso8601String(),
            'target' => $target,
        ], fn (?string $value): bool => $value !== null && $value !== ''));
    }

    /**
     * Connector v2 (ADR-068): install the update WordPress offers for one plugin / theme / core (403 when off).
     *
     * @return array<string, mixed> ok, from_version, to_version, message
     */
    public function applyUpdate(CoreConnection $connection, string $type, string $item): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/updates', ['type' => $type, 'item' => $item], (int) config('moxdop-wordpress.update_timeout_seconds', 300));
    }

    /**
     * ADR-070 (plugin ≥ 1.4.0, "SEO fixes" enabled by the site admin): apply a batch of changes.
     *
     * @param  list<array<string, mixed>>  $changes
     * @return array{results: list<array<string, mixed>>}
     */
    public function applyFixes(CoreConnection $connection, array $changes): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/fixes', ['changes' => $changes], 120);
    }

    /**
     * Restore the previous values of earlier changes (only where nobody changed them since).
     *
     * @param  list<string>  $changeIds
     * @return array{results: list<array<string, mixed>>}
     */
    public function undoFixes(CoreConnection $connection, array $changeIds): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/fixes/undo', ['change_ids' => array_values($changeIds)], 120);
    }

    /** ADR-070: save a new version of a page as a separate draft copy ("Content updates" enabled). */
    public function createContentDraft(CoreConnection $connection, int $objectId, string $title, string $html, string $reference): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/content-drafts', ['object_id' => $objectId, 'title' => $title, 'content_html' => $html, 'reference' => $reference], 60);
    }

    /** ADR-070: second approval, the draft copy replaces the live page (undo = undoFixes([change_id])). */
    public function applyContentDraft(CoreConnection $connection, int $draftId): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/content-drafts/apply', ['draft_id' => $draftId], 60);
    }

    /**
     * 1.8.0 ("Site building" enabled by the site admin): what a builder needs to know first: ACF / Elementor, post
     * types, ACF field groups and types, Elementor templates, menus, settings and what the builder already made.
     *
     * @return array<string, mixed>
     */
    public function buildInspect(CoreConnection $connection): array
    {
        return $this->write($connection, 'GET', '/moxdop/v1/build', null, 60);
    }

    /**
     * 1.8.0: applies site-building operations in order (acf_import, post, elementor_template, media, menu, settings,
     * trash); one result per operation.
     *
     * @param  list<array<string, mixed>>  $operations
     * @return array{results: list<array<string, mixed>>}
     */
    public function build(CoreConnection $connection, array $operations): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/build', ['operations' => array_values($operations)], (int) config('moxdop-wordpress.build_timeout_seconds', 55));
    }

    /**
     * 1.8.0: undoes earlier build operations by change_id in the given order (newest first). Values changed on the site
     * since the build come back as changed_since unless forced.
     *
     * @param  list<string>  $changeIds
     * @return array{results: list<array<string, mixed>>}
     */
    public function buildUndo(CoreConnection $connection, array $changeIds, bool $force = false): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/build/undo', ['change_ids' => array_values($changeIds), 'force' => $force], (int) config('moxdop-wordpress.build_timeout_seconds', 55));
    }

    /**
     * 1.26.0: one tool of the site's Claude / ChatGPT connection (`list` = the tools the site admin's level allows).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function aiTool(CoreConnection $connection, string $tool, array $arguments): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/ai/tool', ['tool' => $tool, 'arguments' => (object) $arguments], (int) config('moxdop-wordpress.ai_tool_timeout_seconds', 180));
    }

    /**
     * 1.28.0 Sorular ve yorumlar: whether the brand switch reached the site and the pages the site admin assigned
     * (key "post:12" / "term:4", title, url, qa_url = the page's question page, published = questions on it).
     *
     * @return array<string, mixed>
     */
    public function showcaseState(CoreConnection $connection): array
    {
        return $this->get($connection, null, '/moxdop/v1/showcase', [], 60);
    }

    /**
     * 1.28.0: the brand switch (`enabled`), the Google reviews (`reviews`) and the published questions per page
     * (`qa`, page key => list); `enabled` = false removes them from the site.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function showcaseApply(CoreConnection $connection, array $data): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/showcase', $data, 120);
    }

    /**
     * 1.4.1: the plugin downloads the ZIP from the signed link, checks its SHA-256 and installs over itself.
     *
     * @return array<string, mixed>
     */
    public function selfUpdate(CoreConnection $connection, string $version, string $packageUrl, string $sha256): array
    {
        return $this->write($connection, 'POST', '/moxdop/v1/self-update', ['version' => $version, 'package_url' => $packageUrl, 'sha256' => $sha256], (int) config('moxdop-wordpress.update_timeout_seconds', 300));
    }

    /**
     * Signed write request. The URL is derived from the paired snapshot URL (same REST base).
     *
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function write(CoreConnection $connection, string $method, string $route, ?array $body, ?int $timeout = null): array
    {
        $credentials = $connection->credential?->encrypted_payload;
        $config = is_array($connection->config) ? $connection->config : [];
        $snapshotUrl = trim((string) ($config['snapshot_url'] ?? ''));
        $clientId = is_array($credentials) ? trim((string) ($credentials['client_id'] ?? '')) : '';
        $secret = is_array($credentials) ? trim((string) ($credentials['shared_secret'] ?? '')) : '';
        if (! $connection->enabled || $snapshotUrl === '' || $clientId === '' || $secret === '' || ! str_contains($snapshotUrl, '/moxdop/v1/snapshot')) {
            throw new RuntimeException('WordPress Connector is not paired or enabled.');
        }
        $url = str_replace('/moxdop/v1/snapshot', $route, $snapshotUrl);
        $this->urlSafety->assertSafePublicHttpUrl($url);

        $payload = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->signed($connection, $method, $url, $route, [], $payload, $clientId, $secret, max(5, $timeout ?? (int) config('moxdop-wordpress.request_timeout_seconds', 30)));
    }

    /** Ways to reach the site, tried in this order after a server refusal: address form × IP version. */
    public const array TRANSPORTS = ['path', 'path_v4', 'query', 'query_v4'];

    /**
     * One signed request. When the web server itself refuses it (an HTML 403/406 page from a hosting firewall, before
     * WordPress runs), it is sent again over IPv4 (hosts that block the MoxDOP server's IPv6 address, seen on Avrupadent
     * 2026-10-09: even the home page answered 403 over IPv6) and through WordPress's other REST address
     * (`/?rest_route=/moxdop/v1/…`, which path rules do not cover). The way that worked is kept for the connection
     * (`config.rest_transport`) and tried first next time. Every connector version accepts both addresses: `rest_route`
     * is signed as a query parameter, the way WordPress hands it to the plugin. A site whose permalinks are "Düz" has no
     * /wp-json/ address (the server's own 404 page) and is reached the same way.
     *
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function signed(CoreConnection $connection, string $method, string $url, string $route, array $query, string $payload, string $clientId, string $secret, int $timeout): array
    {
        $known = (string) data_get($connection->config, 'rest_transport', 'path');
        if ($known === 'pull' && ! $this->directAgain($connection, $url, $clientId, $secret)) {
            return $this->pulled($connection, $method, $url, $route, $query, $payload, $secret, $timeout);
        }
        $known = (string) data_get($connection->config, 'rest_transport', 'path');
        $known = in_array($known, self::TRANSPORTS, true) ? $known : 'path';
        $order = str_contains($url, '/wp-json/') ? array_values(array_unique([$known, ...self::TRANSPORTS]))
            : array_values(array_unique([str_ends_with($known, '_v4') ? 'path_v4' : 'path', 'path', 'path_v4']));
        try {
            foreach ($order as $i => $transport) {
                $viaQuery = str_starts_with($transport, 'query');
                try {
                    $response = $this->send($method, $viaQuery ? self::queryUrl($url) : $url, $route, $viaQuery ? $query + ['rest_route' => $route] : $query,
                        $payload, $clientId, $secret, $timeout, str_ends_with($transport, '_v4'));
                } catch (ConnectionException $e) {
                    // moximu.com 2026-11-09: the host firewall drops the MoxDOP server's packets, so not even the TCP
                    // connection opens (cURL "Connection timed out" / "Failed to connect"). Nothing reached the site, so
                    // nothing can run twice: when the site asks for its work itself, the request goes that way.
                    if (self::neverConnected($e) && WordPressConnectorCommands::available($connection)) {
                        WordPressConnectorCommands::setTransport($connection, 'pull');

                        return $this->pulled($connection, $method, $url, $route, $query, $payload, $secret, $timeout);
                    }
                    throw $e;
                }
                if (! $viaQuery && $i < count($order) - 1 && self::addressMissing($response['response'])) {
                    continue;
                }
                if (self::serverRefusal($response['response'])) {
                    if ($i < count($order) - 1) {
                        continue;
                    }
                    if (WordPressConnectorCommands::available($connection)) {
                        // Every way in is refused but the site fetches work itself (1.13.0): from now on it goes that way.
                        WordPressConnectorCommands::setTransport($connection, 'pull');

                        return $this->pulled($connection, $method, $url, $route, $query, $payload, $secret, $timeout);
                    }
                }
                $data = $this->verifiedData($response['response'], $secret, $response['nonce'], (string) parse_url($url, PHP_URL_HOST));
                if (str_ends_with($transport, '_v4')) {
                    PublicHttpFetcher::preferIpv4((string) parse_url($url, PHP_URL_HOST));
                }
                if ($transport !== (string) data_get($connection->config, 'rest_transport', 'path')) {
                    WordPressConnectorCommands::setTransport($connection, $transport);
                }
                $this->markHealthy($connection);

                return $data;
            }
            throw new RuntimeException('WordPress Connector request was not sent.');
        } catch (Throwable $e) {
            $this->markUnhealthy($connection, $e);
            throw $e;
        }
    }

    /** The TCP connection never opened (a dropped or refused connect), so the request did not reach the site. */
    private static function neverConnected(ConnectionException $e): bool
    {
        return (bool) preg_match('/cURL error (?:7|28): (?:Failed to connect|Couldn\'t connect|Could not connect|Connection timed out after|Connection refused)/i', $e->getMessage());
    }

    /**
     * A site that fetches its work itself because its host refused MoxDOP is tried directly again at most every 15
     * minutes, with a signed health read only (nothing that changes the site, so nothing can run twice). When the site
     * answers (Avrupadent 2026-10-19: the refusal was a TR-only GeoIP rule in its .htaccess, removed by yakup), the
     * connection goes back to direct requests by itself, like every other site.
     */
    private function directAgain(CoreConnection $connection, string $url, string $clientId, string $secret): bool
    {
        if (! Cache::add('wordpress-connector:direct-probe:'.$connection->id, 1, 900)) {
            return false;
        }
        $healthUrl = (string) preg_replace('#/moxdop/v1/.*$#', '/moxdop/v1/health', $url);
        try {
            $response = $this->send('GET', $healthUrl, '/moxdop/v1/health', [], '', $clientId, $secret, 15);
            if (self::serverRefusal($response['response'])) {
                return false;
            }
            $this->verifiedData($response['response'], $secret, $response['nonce'], (string) parse_url($url, PHP_URL_HOST));
        } catch (Throwable) {
            return false;
        }
        WordPressConnectorCommands::setTransport($connection, 'path');

        return true;
    }

    /**
     * 1.13.0: the request waits until the site fetches it, runs it and returns the signed answer (checked as usual).
     *
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function pulled(CoreConnection $connection, string $method, string $url, string $route, array $query, string $payload, string $secret, int $timeout): array
    {
        try {
            $response = app(WordPressConnectorCommands::class)->call($connection, $method, $route, $query, $payload,
                min((int) config('moxdop-wordpress.pull_wait_seconds', 150), max(60, $timeout * 3)));
            $data = $this->verifiedData($response['response'], $secret, $response['nonce'], (string) parse_url($url, PHP_URL_HOST));
            $this->markHealthy($connection);

            return $data;
        } catch (Throwable $e) {
            $this->markUnhealthy($connection, $e);
            throw $e;
        }
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array{response: Response, nonce: string}
     */
    private function send(string $method, string $url, string $route, array $query, string $payload, string $clientId, string $secret, int $timeout, bool $ipv4 = false): array
    {
        ksort($query, SORT_STRING);
        $timestamp = (string) CarbonImmutable::now('UTC')->getTimestamp();
        $nonce = (string) Str::uuid();
        $canonical = implode("\n", [$method, $route, http_build_query($query, '', '&', PHP_QUERY_RFC3986), $timestamp, $nonce, hash('sha256', $payload)]);
        $request = Http::acceptJson()
            ->withUserAgent('MoxDOP-WordPress-Connector/'.config('moxdop-wordpress.connector_version', '1.0.0'))
            ->withHeaders([
                self::HEADER_CLIENT => $clientId,
                self::HEADER_TIMESTAMP => $timestamp,
                self::HEADER_NONCE => $nonce,
                self::HEADER_SIGNATURE => hash_hmac('sha256', $canonical, $secret),
            ])
            ->withOptions(['allow_redirects' => false] + ($ipv4 ? ['force_ip_resolve' => 'v4'] : []))
            ->timeout($timeout);
        $target = $query === [] ? $url : $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $response = match ($method) {
            'POST' => $request->withBody($payload, 'application/json')->post($target),
            'GET' => $request->get($target),
            default => $request->delete($target),
        };

        return ['response' => $response, 'nonce' => $nonce];
    }

    /** "https://site/wp-json/moxdop/v1/fixes" → "https://site/" (the REST route then goes in `rest_route`). */
    public static function queryUrl(string $url): string
    {
        return substr($url, 0, (int) strpos($url, '/wp-json/')).'/';
    }

    /** The web server (not WordPress) refused: 403 / 406 / 415 with a page that is not the connector's JSON. */
    public static function serverRefusal(Response $response): bool
    {
        return in_array($response->status(), [403, 406, 415], true) && ! is_array(json_decode($response->body(), true));
    }

    /** Nobody answered at the address: 404 with a page that is not WordPress's JSON, so the connector did not run. */
    private static function addressMissing(Response $response): bool
    {
        return $response->status() === 404 && ! is_array(json_decode($response->body(), true));
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function get(CoreConnection $connection, ?string $urlKey, string $route, array $query = [], ?int $timeout = null): array
    {
        $credentials = $connection->credential?->encrypted_payload;
        $config = is_array($connection->config) ? $connection->config : [];
        $url = trim((string) ($config[$urlKey ?? 'snapshot_url'] ?? ''));
        if ($urlKey === null) {
            // A route without its own paired URL lives next to the snapshot route (same REST base).
            $url = str_contains($url, '/moxdop/v1/snapshot') ? str_replace('/moxdop/v1/snapshot', $route, $url) : '';
        }
        $clientId = is_array($credentials) ? trim((string) ($credentials['client_id'] ?? '')) : '';
        $secret = is_array($credentials) ? trim((string) ($credentials['shared_secret'] ?? '')) : '';

        if (! $connection->enabled || $url === '' || $clientId === '' || $secret === '') {
            throw new RuntimeException('WordPress Connector is not paired or enabled.');
        }
        $this->urlSafety->assertSafePublicHttpUrl($url);

        return $this->signed($connection, 'GET', $url, $route, $query, '', $clientId, $secret, $timeout ?? max(5, (int) config('moxdop-wordpress.request_timeout_seconds', 30)));
    }

    /** Connector WP_Error code => the site switch (WordPress › Ayarlar › MoxDOP Connector) that refuses the request. */
    private const array SITE_SWITCHES = [
        'moxdop_fixes_disabled' => 'SEO düzeltmeleri',
        'moxdop_content_disabled' => 'İçerik güncelleme',
        'moxdop_self_update_disabled' => 'Eklenti güncellemesi',
        'moxdop_updates_disabled' => 'Onaylı güncelleme',
        'moxdop_build_disabled' => 'Site kurulumu',
        'moxdop_drafts_disabled' => 'Taslak oluşturma',
        'moxdop_login_disabled' => 'Tek tık giriş',
        'moxdop_schedule_disabled' => 'Zamanlanmış taslak',
    ];

    /** Why the site refused, in words the operator can act on (the HTTP status stays at the end for searching). */
    public static function refusal(int $status, string $code, string $body = '', string $server = ''): string
    {
        $switch = self::SITE_SWITCHES[$code] ?? null;
        // Who answered: a WAF page names itself (Wordfence, Cloudflare, ModSecurity, Imunify, LiteSpeed …).
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(mb_substr($body, 0, 4000))));
        $who = collect(['Wordfence', 'Cloudflare', 'ModSecurity', 'mod_security', 'Imunify', 'Sucuri', 'LiteSpeed', 'iThemes', 'Solid Security', 'All In One WP Security', 'BulletProof', 'NinjaFirewall'])
            ->first(fn (string $name): bool => stripos($text.' '.$server, $name) !== false);
        $evidence = trim(($who !== null ? $who.' · ' : '').($server !== '' ? 'sunucu: '.$server.' · ' : '').($text !== '' ? 'yanıtın başı: "'.mb_substr($text, 0, 140).'"' : ''), ' ·');

        return match (true) {
            $switch !== null => sprintf('Sitede "%s" izni kapalı: WordPress › Ayarlar › MoxDOP Connector ekranında bu kutuyu işaretleyip kaydedin, sonra tekrar deneyin. (HTTP %d)', $switch, $status),
            in_array($code, ['moxdop_auth_failed', 'moxdop_not_paired'], true) => sprintf('Eklenti bu MoxDOP eşleşmesini tanımıyor (eklenti silinip yeniden kurulduysa eşleşme sıfırlanır). "Eşleştirmeyi döndür" ile yeni kod alıp sitede girin. (HTTP %d)', $status),
            $status === 403 => 'Site isteği reddetti: eklenti değil, sitenin güvenlik eklentisi ya da güvenlik duvarı (Wordfence, Cloudflare, sunucu) engelliyor olabilir; /wp-json/moxdop/ adresine izin verilmeli. (HTTP 403'.($evidence !== '' ? ' · '.$evidence : '').')',
            default => 'WordPress Connector returned HTTP '.$status.'.',
        };
    }

    /** @return array<string, mixed> */
    private function verifiedData(Response $response, string $secret, string $requestNonce, string $host): array
    {
        if ($response->redirect()) {
            throw new RuntimeException('WordPress Connector refused an unexpected redirect.');
        }
        $status = $response->status();
        if (in_array($status, [429, 502, 503, 504], true)
            || ($status >= 500 && PublicHttpFetcher::isDatabaseErrorPage($status, substr($response->body(), 0, 65536)))) {
            throw new WordPressConnectorBusyException($status, WordPressConnectorBusyException::retryAfter($response->header('Retry-After'), $status === 429 ? 30 : 60));
        }
        if (! $response->successful()) {
            throw new RuntimeException(self::refusal($status, (string) ($response->json('code') ?? ''), $response->body(), (string) $response->header('Server')));
        }

        $body = $response->body();
        if (strlen($body) > max(1024, (int) config('moxdop-wordpress.max_response_bytes', 5 * 1024 * 1024))) {
            throw new RuntimeException('WordPress Connector response exceeded the configured limit.');
        }

        // Output around the JSON is cut away; without JSON it is the site's problem, named with the start of the answer.
        $decoded = self::decodeBody($body);
        if ($decoded === null) {
            throw WordPressConnectorSiteException::fromBody($host, $body);
        }
        if (! is_array($decoded['data'] ?? null) || ! is_array($decoded['meta'] ?? null)) {
            throw new RuntimeException('WordPress Connector returned an invalid response envelope.');
        }

        $meta = $decoded['meta'];
        $serverTime = (int) ($meta['server_time'] ?? 0);
        $responseNonce = (string) ($meta['request_nonce'] ?? '');
        $provided = (string) ($meta['signature'] ?? '');
        $skew = abs(CarbonImmutable::now('UTC')->getTimestamp() - $serverTime);
        if ($responseNonce === '' || ! hash_equals($requestNonce, $responseNonce)
            || $skew > max(60, (int) config('moxdop-wordpress.signature_clock_skew_seconds', 300))) {
            throw new RuntimeException('WordPress Connector response freshness verification failed.');
        }

        $sign = fn (mixed $data): string => hash_hmac('sha256', implode("\n", [
            (string) $serverTime,
            $responseNonce,
            hash('sha256', $this->json->encode($data)),
        ]), $secret);
        // An empty JSON object ({} — e.g. a tool schema without properties) decodes to [] and would re-encode as [];
        // the second try keeps objects as they were sent. A host whose php.ini still sets serialize_precision to 17
        // signs 0.1 as 0.10000000000000001, one with 100 as its exact decimal expansion (Elementor trees carry such
        // floats), so both are tried with those settings too.
        $matches = fn (): bool => hash_equals($sign($decoded['data']), strtolower($provided))
            || hash_equals($sign(self::decodeData($body)), strtolower($provided));
        if ($provided === '' || (! $matches()
            && ! self::withSerializePrecision(17, $matches)
            && ! self::withSerializePrecision(100, $matches))) {
            throw new RuntimeException('WordPress Connector response signature verification failed.');
        }

        return $decoded['data'];
    }

    /** @param callable(): bool $check */
    private static function withSerializePrecision(int $precision, callable $check): bool
    {
        $previous = ini_get('serialize_precision');
        if ((string) $previous === (string) $precision) {
            return false;
        }
        ini_set('serialize_precision', (string) $precision);
        try {
            return $check();
        } finally {
            ini_set('serialize_precision', (string) $previous);
        }
    }

    /** The envelope's `data` with JSON objects kept as objects (stdClass), for the signature check. */
    private static function decodeData(string $body): mixed
    {
        $text = preg_replace('/^(?:\xEF\xBB\xBF|\s)+/', '', $body) ?? $body;
        $decoded = json_decode($text);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $start = strpos($text, '{"data":');
            $end = strrpos($text, '}');
            $decoded = $start === false || $end === false || $end < $start ? null : json_decode(substr($text, $start, $end - $start + 1));
        }

        return $decoded instanceof \stdClass ? ($decoded->data ?? null) : null;
    }

    /**
     * The decoded answer, also when a byte order mark or other output surrounds the JSON (a plugin, shortcode or PHP
     * notice printing into the REST response): then the text from the first {"data": to the last } is decoded again.
     * The nonce and signature checks that follow cover the data, so the cut never weakens them. Null without JSON;
     * JSON that is not an object or list comes back as [] (an invalid envelope).
     *
     * @return array<mixed>|null
     */
    private static function decodeBody(string $body): ?array
    {
        $text = preg_replace('/^(?:\xEF\xBB\xBF|\s)+/', '', $body) ?? $body;
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return is_array($decoded) ? $decoded : [];
        }
        $start = strpos($text, '{"data":');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
    }

    private function markHealthy(CoreConnection $connection): void
    {
        $connection->forceFill(['last_success_at' => now(), 'last_error' => null])->save();
    }

    private function markUnhealthy(CoreConnection $connection, Throwable $error): void
    {
        $connection->forceFill([
            'last_error' => Str::limit(preg_replace('/[\r\n]+/', ' ', $error->getMessage()) ?? 'Connector request failed.', 500),
        ])->save();
    }
}
