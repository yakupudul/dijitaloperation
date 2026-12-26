<?php

namespace App\Support\Integrations\WordPress;

use App\Models\DigitalAsset;
use App\Services\BrandSetup\BrandSetupMatcher;
use InvalidArgumentException;

final class WordPressConnectorUrlGuard
{
    /**
     * @param  list<string>  $candidateUrls
     */
    public function assertMatchesAsset(DigitalAsset $asset, array $candidateUrls): void
    {
        $assetHosts = array_values(array_unique(array_filter([
            $this->host((string) $asset->primary_url),
            $this->host((string) $asset->domain),
        ])));

        if ($assetHosts === []) {
            throw new InvalidArgumentException('Website Digital Asset has no valid host.');
        }

        // A site in a folder of a shared host (https://www.kralsoftware.com/newbyangn) pairs only with the WordPress there.
        $folder = BrandSetupMatcher::basePath((string) $asset->primary_url);

        foreach ($candidateUrls as $candidateUrl) {
            $candidateHost = $this->host($candidateUrl);
            if ($candidateHost === null || ! in_array($candidateHost, $assetHosts, true)) {
                throw new InvalidArgumentException('WordPress connector site host does not match the Website Digital Asset.');
            }
            $candidatePath = BrandSetupMatcher::basePath($candidateUrl);
            if ($folder !== '' && $candidatePath !== $folder && ! str_starts_with($candidatePath, $folder.'/')) {
                throw new InvalidArgumentException('WordPress connector site folder does not match the Website Digital Asset.');
            }
        }
    }

    public function assertHttpsEndpoint(string $url): void
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || trim((string) ($parts['host'] ?? '')) === '') {
            throw new InvalidArgumentException('WordPress connector endpoint must be an absolute HTTPS URL.');
        }
    }

    public function assertConnectorEndpoint(string $url, string $operation): void
    {
        $path = rtrim((string) parse_url(trim($url), PHP_URL_PATH), '/');
        $expected = '/wp-json/moxdop/v1/'.trim($operation, '/');
        if (! str_ends_with($path, $expected)) {
            throw new InvalidArgumentException('WordPress connector endpoint path is invalid.');
        }
    }

    /**
     * A WordPress whose permalinks are "Düz" (how a new one starts) has no /wp-json/ address: its REST API answers at
     * "https://site/index.php?rest_route=/moxdop/v1/status".
     */
    public static function isPlainPermalink(string $url): bool
    {
        return self::restRoute($url) !== '';
    }

    /**
     * The address in the form MoxDOP keeps for every site ("https://site/wp-json/moxdop/v1/status"); the requests of a
     * plain permalink site go through `rest_route` (WordPressConnectorClient::queryUrl).
     */
    public static function pathForm(string $url): string
    {
        $url = trim($url);
        $route = self::restRoute($url);
        if ($route === '') {
            return $url;
        }

        return preg_replace('#(?:/index\.php)?/*$#', '', (string) strtok($url, '?')).'/wp-json/'.ltrim($route, '/');
    }

    private static function restRoute(string $url): string
    {
        parse_str((string) parse_url(trim($url), PHP_URL_QUERY), $query);

        return is_string($query['rest_route'] ?? null) ? $query['rest_route'] : '';
    }

    private function host(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (! str_contains($value, '://')) {
            $value = 'https://'.$value;
        }

        $host = parse_url($value, PHP_URL_HOST);
        if (! is_string($host) || trim($host) === '') {
            return null;
        }

        return preg_replace('/^www\./i', '', strtolower(trim($host))) ?: null;
    }
}
