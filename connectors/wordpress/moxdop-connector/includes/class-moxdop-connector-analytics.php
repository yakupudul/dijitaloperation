<?php

defined('ABSPATH') || exit;

/**
 * 1.39.0: how many people the site brings and how they reach the business (WhatsApp, phone, form). A small inline
 * script on every page reports straight to MoxDOP, so the site's own server carries nothing and cached pages are
 * measured too. MoxDOP says whether the site is measured and where to report, with every ask (Commands). Links and
 * messages are never changed. People who edit the site are not counted, also after they sign out on the same browser.
 * The "Analiz" tab shows the numbers inside the MoxDOP menu; MoxDOP keeps and counts them, the site asks when it opens.
 */
final class MoxDOP_Connector_Analytics
{
    const PAGE = 'moxdop-analytics';

    /** ['on' => bool, 'url' => string, 'rules' => [['e' => name, 'q' => selector]]]; read on every page, autoloaded. */
    const OPTION = 'moxdop_connector_measurement';

    const ACTION = 'moxdop_analytics';

    const PATH = '/api/connectors/wordpress/analytics';

    /** A ready choice ("hafta") or two days ("2026-12-01_2026-12-10"); MoxDOP decides whether it knows it. */
    const PERIOD = '/^(?:[a-z]{2,8}|\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2})$/';

    public function register()
    {
        add_action('wp_head', [$this, 'script'], 99);
        add_action('init', [$this, 'upgraded'], 30);
        if (is_admin()) {
            add_action('admin_menu', [$this, 'menu'], 11);
            add_action('admin_enqueue_scripts', [$this, 'assets']);
            add_action('admin_footer', [$this, 'leave_out']);
            add_action('wp_ajax_'.self::ACTION, [$this, 'numbers']);
        }
    }

    /** Right after the update the site asks MoxDOP at the next visit instead of waiting for the next quarter of an hour. */
    public function upgraded()
    {
        if (get_option(self::OPTION) === false) {
            add_option(self::OPTION, ['on' => false, 'url' => '', 'rules' => []], '', 'yes');
            update_option(MoxDOP_Connector_Commands::ATTEMPT_OPTION, 0, true);
        }
    }

    /** What MoxDOP said with the last ask. A change empties the page cache once, so cached pages carry the script (or lose it). */
    public static function apply($settings)
    {
        if (! is_array($settings)) {
            return;
        }
        $url = (string) ($settings['url'] ?? '');
        $next = ['on' => ! empty($settings['on']) && wp_parse_url($url, PHP_URL_SCHEME) === 'https', 'url' => esc_url_raw($url), 'rules' => []];
        foreach (array_slice((array) ($settings['rules'] ?? []), 0, 20) as $rule) {
            $name = is_array($rule) ? preg_replace('/[^a-z0-9_-]/', '', (string) ($rule['e'] ?? '')) : '';
            $selector = is_array($rule) ? substr((string) ($rule['q'] ?? ''), 0, 200) : '';
            if ($name !== '' && $selector !== '') {
                $next['rules'][] = ['e' => $name, 'q' => $selector];
            }
        }
        $now = self::settings();
        if ($now === $next) {
            return;
        }
        update_option(self::OPTION, $next, true);
        if ($next['on'] || $now['on']) {
            MoxDOP_Connector_AI_Full::purge();
        }
    }

    public static function settings()
    {
        $saved = get_option(self::OPTION);

        return is_array($saved) ? $saved + ['on' => false, 'url' => '', 'rules' => []] : ['on' => false, 'url' => '', 'rules' => []];
    }

    /* ------------------------------------------------------------------ the site's pages */

    public function script()
    {
        $settings = self::settings();
        if (! $settings['on'] || is_feed() || is_embed() || is_preview() || is_customize_preview() || isset($_GET['elementor-preview'])) {
            return;
        }
        if (is_user_logged_in() && current_user_can('edit_posts')) {
            $this->leave_out();

            return;
        }
        $code = (string) file_get_contents(MOXDOP_CONNECTOR_DIR.'assets/visits.js');
        $page = wp_json_encode(['u' => $settings['url'], 'n' => self::page_name(), 'r' => $settings['rules']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($code === '' || ! is_string($page)) {
            return;
        }
        // Speed plugins hold scripts back until the visitor moves; a visitor who only reads would not be counted.
        echo '<script data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-noptimize="1" data-cfasync="false" nowprocket>'.str_replace('/*settings*/{}', $page, trim($code))."</script>\n";
    }

    /** The page's own name, without the site name and separators of the browser title. */
    private static function page_name()
    {
        if (is_front_page()) {
            $name = get_locale() === 'tr_TR' || strpos((string) get_locale(), 'tr') === 0 ? 'Ana sayfa' : get_the_title((int) get_option('page_on_front'));
        } elseif (is_404()) {
            $name = 'Bulunamayan sayfa';
        } elseif (is_search()) {
            $name = 'Site içi arama';
        } elseif (is_singular()) {
            $name = get_the_title(get_queried_object_id());
        } elseif (is_category() || is_tag() || is_tax()) {
            $name = single_term_title('', false);
        } elseif (is_post_type_archive()) {
            $name = post_type_archive_title('', false);
        } elseif (is_home()) {
            $name = get_option('page_for_posts') ? get_the_title((int) get_option('page_for_posts')) : 'Blog';
        } else {
            $name = wp_strip_all_tags((string) get_the_archive_title());
        }
        $name = trim(html_entity_decode(wp_strip_all_tags((string) $name), ENT_QUOTES, 'UTF-8'));

        return function_exists('mb_substr') ? mb_substr($name, 0, 120) : substr($name, 0, 120);
    }

    /** This browser belongs to someone who edits the site: its visits are not counted. */
    public function leave_out()
    {
        if (current_user_can('edit_posts')) {
            echo "<script>try{localStorage.setItem('_sx','1')}catch(e){}</script>\n";
        }
    }

    /* ------------------------------------------------------------------ the Analiz tab */

    public function menu()
    {
        MoxDOP_Connector_Admin_UI::add(self::PAGE, 'Analiz', [$this, 'screen'], 1);
    }

    public function assets()
    {
        if ((isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '') !== self::PAGE) {
            return;
        }
        $base = plugins_url('assets/', MOXDOP_CONNECTOR_FILE);
        wp_enqueue_style('moxdop-analiz', $base.'analiz.css', [], MOXDOP_CONNECTOR_VERSION);
        wp_enqueue_script('moxdop-analiz', $base.'analiz.js', [], MOXDOP_CONNECTOR_VERSION, true);
    }

    public function screen()
    {
        MoxDOP_Connector_Admin_UI::open(self::PAGE, '');
        // The screen writes the period behind the address. add_query_arg drops the "=" of an empty value, so it is added here.
        $url = add_query_arg(['action' => self::ACTION, '_wpnonce' => wp_create_nonce(self::ACTION)], admin_url('admin-ajax.php')).'&donem=';
        echo '<div class="anz" data-analiz="'.esc_url($url).'" data-heading="h1"></div>';
        MoxDOP_Connector_Admin_UI::close();
    }

    /** The screen's own request: MoxDOP's answer for one period, kept for a minute. */
    public function numbers()
    {
        if (! current_user_can('manage_options') || ! check_ajax_referer(self::ACTION, '_wpnonce', false)) {
            wp_send_json_error(['message' => 'Oturum süresi doldu, sayfayı yenileyin.'], 403);
        }
        $period = isset($_GET['donem']) ? sanitize_key(wp_unslash($_GET['donem'])) : 'ay';
        if (preg_match(self::PERIOD, $period) !== 1) {
            $period = 'ay';
        }
        $kept = get_transient('moxdop_analytics_'.$period);
        $report = is_array($kept) ? $kept : $this->ask($period);
        if (! is_array($report)) {
            wp_send_json_error(['message' => (new MoxDOP_Connector_Secrets)->read() === null ? 'Site MoxDOP\'a bağlı değil.' : 'Sayılar şu an alınamadı.'], 502);
        }
        set_transient('moxdop_analytics_'.$period, $report, 60);
        wp_send_json_success($report);
    }

    /** @return array<string, mixed>|null */
    private function ask($period)
    {
        $credentials = (new MoxDOP_Connector_Secrets)->read();
        $app = (string) get_option('moxdop_connector_app_url');
        if (! is_array($credentials) || wp_parse_url($app, PHP_URL_SCHEME) !== 'https') {
            return null;
        }
        $body = wp_json_encode(['period' => $period, 'plugin_version' => MOXDOP_CONNECTOR_VERSION]);
        $installation = (string) get_option('moxdop_connector_installation_id');
        $timestamp = (string) time();
        $nonce = wp_generate_uuid4();
        $response = wp_safe_remote_post(untrailingslashit($app).self::PATH, [
            'timeout' => 20, 'redirection' => 0, 'sslverify' => true, 'body' => $body,
            'headers' => [
                'Content-Type' => 'application/json', 'Accept' => 'application/json',
                'X-MoxDOP-Client' => $credentials['client_id'], 'X-MoxDOP-Installation' => $installation,
                'X-MoxDOP-Timestamp' => $timestamp, 'X-MoxDOP-Nonce' => $nonce,
                'X-MoxDOP-Signature' => hash_hmac('sha256', implode("\n", ['POST', self::PATH, '', $timestamp, $nonce, hash('sha256', $body)]), $credentials['shared_secret']),
            ],
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        $data = is_array($decoded) ? ($decoded['data'] ?? null) : null;
        $meta = is_array($decoded) ? (array) ($decoded['meta'] ?? []) : [];
        if (! is_array($data) || ! is_array($data['report'] ?? null)) {
            return null;
        }
        $expected = hash_hmac('sha256', implode("\n", [(string) ($meta['server_time'] ?? ''), $nonce, hash('sha256', MoxDOP_Connector_Canonical_JSON::encode($data))]), $credentials['shared_secret']);

        if (($meta['request_nonce'] ?? '') !== $nonce || ! hash_equals($expected, (string) ($meta['signature'] ?? ''))) {
            return null;
        }
        if (array_key_exists('measurement', $data)) {
            self::apply($data['measurement']);
        }

        return $data['report'];
    }
}
