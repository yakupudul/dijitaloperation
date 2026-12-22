<?php

namespace App\Services\SiteAnalytics;

/**
 * Where a visit came from, read from the address it opened and the page that linked to it. The site sends both as they
 * are, so a new rule here also fits sites that run an older connector.
 */
final class TrafficSource
{
    public const string GOOGLE_ADS = 'google_ads';

    public const string META_ADS = 'meta_ads';

    public const string DIRECT = 'dogrudan';

    /** key => [name, "came from" form used in a visitor's path] */
    public const array NAMES = [
        self::GOOGLE_ADS => ['Google reklamı', 'Google reklamından geldi'],
        'google' => ['Google araması', 'Google aramasından geldi'],
        'harita' => ['Harita kaydı', 'Harita kaydından geldi'],
        self::META_ADS => ['Meta reklamı', 'Instagram ya da Facebook reklamından geldi'],
        'instagram' => ['Instagram', 'Instagram\'dan geldi'],
        'facebook' => ['Facebook', 'Facebook\'tan geldi'],
        'chatgpt' => ['ChatGPT', 'ChatGPT\'den geldi'],
        'yapay_zeka' => ['Diğer yapay zekâ', 'Yapay zekâ uygulamasından geldi'],
        'arama' => ['Diğer arama motorları', 'Başka bir arama motorundan geldi'],
        'sosyal' => ['Diğer sosyal medya', 'Sosyal medyadan geldi'],
        'mesaj' => ['Mesajdaki bağlantı', 'Mesajdaki bir bağlantıdan geldi'],
        'site' => ['Başka site', 'Başka bir siteden geldi'],
        self::DIRECT => ['Doğrudan', 'Doğrudan geldi'],
    ];

    private const array PAID = ['cpc', 'ppc', 'paid', 'paidsearch', 'paid_search', 'paid_social', 'paidsocial', 'paid-social', 'ads', 'ad', 'display', 'reklam'];

    /** referrer host pattern => source */
    private const array HOSTS = [
        '~(^|\.)maps\.google\.|^com\.google\.android\.apps\.maps$~' => 'harita',
        '~(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com)$|^com\.openai\.chatgpt$~' => 'chatgpt',
        '~(^|\.)(perplexity\.ai|gemini\.google\.com|copilot\.microsoft\.com|claude\.ai|grok\.com|deepseek\.com|you\.com)$~' => 'yapay_zeka',
        '~(^|\.)google\.[a-z.]{2,7}$|^com\.google\.android\.(googlequicksearchbox|gm)$~' => 'google',
        '~(^|\.)(bing\.com|yandex\.[a-z.]{2,7}|ya\.ru|duckduckgo\.com|yahoo\.com|ecosia\.org|search\.brave\.com|qwant\.com|startpage\.com)$~' => 'arama',
        '~(^|\.)instagram\.com$|^com\.instagram\.android$~' => 'instagram',
        '~(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$|^com\.facebook\.~' => 'facebook',
        '~(^|\.)(whatsapp\.com|wa\.me|t\.me|telegram\.org)$|^(com\.whatsapp|org\.telegram)~' => 'mesaj',
        '~(^|\.)(tiktok\.com|twitter\.com|x\.com|t\.co|youtube\.com|youtu\.be|linkedin\.com|lnkd\.in|pinterest\.[a-z.]{2,7}|threads\.(net|com)|reddit\.com|snapchat\.com)$|^com\.(linkedin|twitter|google\.android\.youtube|zhiliaoapp)~' => 'sosyal',
    ];

    /**
     * @param  array<string, string>  $query  the marketing parameters of the opened address
     * @return array{source: string, network: ?string, click_id: ?string, campaign: ?string}
     */
    public static function read(string $referrer, array $query): array
    {
        $get = fn (string $key): string => trim((string) ($query[$key] ?? ''));
        $source = mb_strtolower($get('utm_source'));
        $medium = mb_strtolower($get('utm_medium'));
        $campaign = $get('utm_campaign') !== '' ? $get('utm_campaign') : $get('gad_campaignid');
        $campaign = $campaign !== '' ? mb_substr($campaign, 0, 190) : null;
        $paid = in_array($medium, self::PAID, true);
        $out = fn (string $key, ?string $network = null, string $click = ''): array => ['source' => $key, 'network' => $network, 'click_id' => $click !== '' ? mb_substr($click, 0, 255) : null, 'campaign' => $campaign];

        foreach (['gclid', 'gbraid', 'wbraid'] as $key) {
            if ($get($key) !== '') {
                return $out(self::GOOGLE_ADS, 'google', $get($key));
            }
        }
        if ($get('gad_source') !== '' || ($paid && str_contains($source, 'google'))) {
            return $out(self::GOOGLE_ADS, 'google');
        }
        $meta = preg_match('~facebook|instagram|meta|^(fb|ig|an|msg)$~', $source) === 1;
        if ($meta && ($paid || str_contains($medium, 'paid'))) {
            return $out(self::META_ADS, 'meta', $get('fbclid'));
        }
        if (preg_match('~gbp|gmb|i[sş]letme[-_ +]?profil|business[-_ ]?profile|google[-_ ]?(my)?[-_ ]?business|google[-_ ]?maps|harita~u', $source.' '.$medium.' '.mb_strtolower((string) $campaign)) === 1) {
            return $out('harita');
        }
        $host = self::host($referrer);
        if ($host !== '' && str_contains(mb_strtolower($referrer), '/maps') && preg_match('~(^|\.)google\.~', $host) === 1) {
            return $out('harita');
        }
        foreach ([[$source, 'chatgpt', 'chatgpt'], [$source, 'openai', 'chatgpt'], [$source, 'perplexity', 'yapay_zeka'], [$source, 'gemini', 'yapay_zeka'], [$source, 'copilot', 'yapay_zeka'],
            [$source, 'instagram', 'instagram'], [$source, 'facebook', 'facebook'], [$source, 'whatsapp', 'mesaj'], [$source, 'tiktok', 'sosyal'], [$source, 'linkedin', 'sosyal'], [$source, 'youtube', 'sosyal'], [$source, 'threads', 'sosyal']] as [$have, $needle, $key]) {
            if ($have !== '' && str_contains($have, $needle)) {
                return $out($key);
            }
        }
        if ($source === 'ig') {
            return $out('instagram');
        }
        if ($source === 'fb') {
            return $out('facebook');
        }
        if ($host !== '') {
            foreach (self::HOSTS as $pattern => $key) {
                if (preg_match($pattern, $host) === 1) {
                    return $out($key);
                }
            }

            return $out('site');
        }
        if ($get('fbclid') !== '') {
            return $out('facebook');
        }
        if ($source !== '') {
            return $out(str_contains($source, 'google') ? 'google' : 'site');
        }

        return $out(self::DIRECT);
    }

    public static function name(string $key): string
    {
        return self::NAMES[$key][0] ?? self::NAMES['site'][0];
    }

    public static function came(string $key): string
    {
        return self::NAMES[$key][1] ?? self::NAMES['site'][1];
    }

    private static function host(string $referrer): string
    {
        $host = mb_strtolower((string) parse_url($referrer, PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
