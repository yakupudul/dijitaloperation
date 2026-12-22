<?php

namespace App\Services\SiteAnalytics;

use App\Models\CoreConnection;
use App\Models\DigitalAsset;
use App\Models\SiteMeter;
use App\Support\ServiceScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Which websites are measured. Every website with the connector gets a meter with its own public key; it starts switched
 * on, except on our demo copies and on a brand we no longer serve. The connector learns its state with every ask
 * (settings), so a switch reaches the site within minutes and no page has to be edited.
 */
final class SiteMeters
{
    public function __construct(private readonly ServiceScope $scope) {}

    public function for(DigitalAsset $site): SiteMeter
    {
        return SiteMeter::query()->firstOrCreate(['digital_asset_id' => $site->id], [
            'public_key' => Str::lower(Str::random(24)),
            'is_enabled' => ! $this->isDemo($site) && $this->isServed($site),
        ]);
    }

    /**
     * The meters of a list of websites, read at once; a site seen for the first time gets its own here.
     *
     * @param  Collection<int, DigitalAsset>  $sites
     * @return array<int, SiteMeter> keyed by site id
     */
    public function forAll(Collection $sites): array
    {
        $known = SiteMeter::query()->whereIn('digital_asset_id', $sites->pluck('id'))->get()->keyBy('digital_asset_id');

        return $sites->mapWithKeys(fn (DigitalAsset $site): array => [$site->id => $known->get($site->id) ?? $this->for($site)])->all();
    }

    /** Our own copies and samples: the only visitors are us. */
    public function isDemo(DigitalAsset $site): bool
    {
        $host = self::host((string) ($site->primary_url ?: $site->domain));

        return collect((array) config('moxdop-site-analytics.demo_hosts'))->contains(fn (string $demo): bool => $host === $demo || str_ends_with($host, '.'.$demo));
    }

    public function isServed(DigitalAsset $site): bool
    {
        return $site->brand_id === null || $this->scope->isBrandOperational($site->brand_id);
    }

    public function switch(DigitalAsset $site, bool $on): SiteMeter
    {
        $meter = $this->for($site);
        $meter->forceFill(['is_enabled' => $on])->save();
        Cache::forget(self::cacheKey($meter->public_key));

        return $meter;
    }

    /**
     * What the connector is told on every ask. Off when the switch is off or the brand is no longer served.
     *
     * @return array{on: bool, url: string, rules: list<array{e: string, q: string}>}
     */
    public function settings(CoreConnection $connection): array
    {
        $site = $connection->digital_asset_id !== null ? DigitalAsset::query()->find($connection->digital_asset_id) : null;
        if ($site === null) {
            return ['on' => false, 'url' => '', 'rules' => []];
        }
        $meter = $this->for($site);
        $rules = array_values(array_filter(array_map(
            fn (mixed $rule): array => ['e' => Str::limit(preg_replace('/[^a-z0-9_-]/', '', mb_strtolower((string) data_get($rule, 'e'))) ?? '', 16, ''), 'q' => mb_substr((string) data_get($rule, 'q'), 0, 200)],
            (array) $meter->rules,
        ), fn (array $rule): bool => strlen($rule['e']) >= 2 && $rule['q'] !== ''));

        return ['on' => $meter->is_enabled && $this->isServed($site), 'url' => rtrim((string) config('app.url'), '/').route('api.site.visit', ['key' => $meter->public_key], false), 'rules' => $rules];
    }

    /**
     * The open meter behind a public key and the hosts it may speak for; null when unknown or off. Asked on every page
     * view, so it is kept for a minute.
     *
     * @return array{id: int, site_id: int, hosts: list<string>}|null
     */
    public function open(string $key): ?array
    {
        $found = Cache::remember(self::cacheKey($key), 60, function () use ($key): array {
            $meter = SiteMeter::query()->with('site')->where('public_key', $key)->where('is_enabled', true)->first();
            if ($meter?->site === null || ! $this->isServed($meter->site)) {
                return [];
            }
            $config = (array) CoreConnection::query()->where('digital_asset_id', $meter->digital_asset_id)->where('type', 'wordpress_connector')->where('enabled', true)->value('config');
            $hosts = array_map(self::host(...), array_filter([$meter->site->primary_url, $meter->site->domain, $config['home_url'] ?? null, $config['site_url'] ?? null], 'is_string'));

            return ['id' => (int) $meter->id, 'site_id' => (int) $meter->digital_asset_id, 'hosts' => array_values(array_unique(array_filter($hosts)))];
        });

        return $found === [] ? null : $found;
    }

    public static function host(string $address): string
    {
        $address = trim(mb_strtolower($address));
        $host = (string) parse_url(str_contains($address, '://') ? $address : 'https://'.$address, PHP_URL_HOST);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function cacheKey(string $key): string
    {
        return 'site-meter.'.$key;
    }
}
