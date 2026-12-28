<?php

/**
 * Run by WordPressConnectorThemeFilesTest in a PHP of its own, because PHP's code cache can only be switched on at start.
 * Just enough of WordPress for the connector to write the files of the active theme in the empty folder $argv[1]. The
 * page of the site check notes what the request has left behind so far, then the notes are printed as JSON.
 */
define('ABSPATH', $argv[1].'/');
define('WP_CONTENT_DIR', $argv[1].'/wp-content');
define('THEME', WP_CONTENT_DIR.'/themes/klinik');

final class WP_Error
{
    public function __construct(private string $code, private string $message) {}

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }
}

$options = [];
$checks = [];

function is_wp_error($value)
{
    return $value instanceof WP_Error;
}
function get_option($name, $default = false)
{
    return $GLOBALS['options'][$name] ?? $default;
}
function add_option($name, $value)
{
    $GLOBALS['options'][$name] = $value;
}
function update_option($name, $value)
{
    $GLOBALS['options'][$name] = $value;
}
function wp_cache_delete() {}
function wp_clean_themes_cache() {}
function wp_get_current_user()
{
    return (object) ['display_name' => 'yonetim'];
}
function get_stylesheet()
{
    return 'klinik';
}
function get_template()
{
    return 'klinik';
}
function get_theme_root()
{
    return WP_CONTENT_DIR.'/themes';
}
function wp_mkdir_p($dir)
{
    return is_dir($dir) || mkdir($dir, 0777, true);
}
function wp_generate_password()
{
    return bin2hex(random_bytes(4));
}
function wp_generate_uuid4()
{
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
}
function wp_json_encode($value, $flags = 0)
{
    return json_encode($value, $flags);
}
function wp_strip_all_tags($text)
{
    return strip_tags($text);
}
function home_url($path)
{
    return 'https://klinik.test'.$path;
}
function add_query_arg($key, $value, $url)
{
    return $url;
}
function wp_remote_get()
{
    $GLOBALS['checks'][] = state();

    return str_contains((string) file_get_contents(THEME.'/inc/changed.php'), 'broken') ? [500, 'Fatal error'] : [200, '<html></html>'];
}
function wp_remote_retrieve_response_code($response)
{
    return $response[0];
}
function wp_remote_retrieve_body($response)
{
    return $response[1];
}
function wp_remote_retrieve_header()
{
    return '';
}

require $argv[2].'/includes/class-moxdop-connector-ai.php';
require $argv[2].'/includes/trait-moxdop-connector-ai-themes.php';
require $argv[2].'/includes/class-moxdop-connector-ai-full.php';

function state(): array
{
    $cache = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    $files = [];
    foreach (['functions.php', 'inc/changed.php', 'inc/gone.php'] as $path) {
        $files[$path] = ['cached' => $cache && opcache_is_script_cached(THEME.'/'.$path), 'returns' => is_file(THEME.'/'.$path) ? include THEME.'/'.$path : null];
    }

    return ['cache_on' => $cache['opcache_enabled'] ?? null, 'restart_pending' => $cache['restart_pending'] ?? null, 'files' => $files, 'log' => get_option(MoxDOP_Connector_AI::LOG_OPTION, [])];
}

function write(array $files): array
{
    $GLOBALS['checks'] = [];
    $result = (new MoxDOP_Connector_AI_Full)->run('write_theme_files', ['files' => $files], ['client_id' => 'moxdop']);

    return ['result' => is_wp_error($result) ? ['error' => $result->get_error_code()] : $result, 'before' => $GLOBALS['checks'][0], 'check' => $GLOBALS['checks'][1], 'after' => state()];
}

mkdir(THEME.'/inc', 0777, true);
file_put_contents(THEME.'/functions.php', "<?php\nreturn 'functions';\n");
file_put_contents(THEME.'/inc/changed.php', "<?php\nreturn 'first';\n");
file_put_contents(THEME.'/inc/gone.php', "<?php\nreturn 'here';\n");
state();

$out = ['change' => write([['path' => 'inc/changed.php', 'content' => "<?php\nreturn 'second';\n"], ['path' => 'inc/gone.php', 'delete' => true]])];
$out['undo'] = ['result' => MoxDOP_Connector_AI::undo_any($out['change']['result']['change_id']), 'after' => state()];
$out['broken'] = write([['path' => 'inc/changed.php', 'content' => "<?php\nreturn 'broken';\n"]]);

echo json_encode($out);
