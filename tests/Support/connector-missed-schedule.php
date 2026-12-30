<?php

/**
 * Run by WordPressConnectorMissedScheduleTest in a PHP of its own, so these stand-ins for WordPress never meet another
 * test's. Just enough of WordPress for MoxDOP_Connector_Missed_Schedule: the posts table in SQLite, the cron list and
 * check_and_publish_future_post as WordPress core writes it. Prints what each run did and what the site holds after.
 */
define('ABSPATH', sys_get_temp_dir().'/moxdop-missed-schedule/');

final class MoxDOP_Connector_Events
{
    const HOOK = 'moxdop_connector_send_events';
}

final class FakeWpdb
{
    public string $posts = 'wp_posts';

    public function __construct(public PDO $pdo) {}

    public function prepare(string $query, ...$args): string
    {
        if (count($args) === 1 && is_array($args[0])) {
            $args = $args[0];
        }

        return preg_replace_callback('/%[sd]/', function (array $m) use (&$args) {
            $value = array_shift($args);

            return $m[0] === '%d' ? (string) (int) $value : $this->pdo->quote((string) $value);
        }, $query);
    }

    /** @return list<string> */
    public function get_col(string $query): array
    {
        return $this->pdo->query($query)->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<object> */
    public function get_results(string $query): array
    {
        return $this->pdo->query($query)->fetchAll(PDO::FETCH_OBJ);
    }
}

$GLOBALS['actions'] = [];
$GLOBALS['options'] = [];
$GLOBALS['cron'] = [];
$GLOBALS['option_writes'] = 0;

function add_action($hook, $callback, $priority = 10)
{
    $GLOBALS['actions'][] = [$hook, is_array($callback) ? get_class($callback[0]).'::'.$callback[1] : 'closure', $priority];
}
function update_option($name, $value, $autoload = null)
{
    $GLOBALS['options'][$name] = ['value' => $value, 'autoload' => $autoload];
    $GLOBALS['option_writes']++;

    return true;
}
function get_option($name, $default = false)
{
    return $GLOBALS['options'][$name]['value'] ?? $default;
}
function get_post_types()
{
    return ['post' => 'post', 'page' => 'page', 'attachment' => 'attachment'];
}
function get_post_status($id)
{
    global $wpdb;
    $status = $wpdb->get_col('SELECT post_status FROM wp_posts WHERE ID = '.(int) $id);

    return $status[0] ?? false;
}
function wp_next_scheduled($hook, $args = [])
{
    foreach ($GLOBALS['cron'] as $event) {
        if ($event['hook'] === $hook && $event['args'] === $args) {
            return $event['time'];
        }
    }

    return false;
}
function wp_schedule_single_event($time, $hook, $args = [])
{
    $GLOBALS['cron'][] = ['time' => $time, 'hook' => $hook, 'args' => $args];

    return true;
}
function wp_clear_scheduled_hook($hook, $args = [])
{
    $GLOBALS['cron'] = array_values(array_filter($GLOBALS['cron'], fn ($e) => ! ($e['hook'] === $hook && $e['args'] === $args)));
}
/** As in wp-includes/post.php: an early event is put back at the post's time, a due post is published. */
function check_and_publish_future_post($post_id)
{
    global $wpdb;
    $row = $wpdb->get_results('SELECT ID, post_status, post_date_gmt FROM wp_posts WHERE ID = '.(int) $post_id)[0] ?? null;
    if (! $row || $row->post_status !== 'future') {
        return;
    }
    $time = strtotime($row->post_date_gmt.' GMT');
    if ($time > time()) {
        wp_clear_scheduled_hook('publish_future_post', [(int) $row->ID]);
        wp_schedule_single_event($time, 'publish_future_post', [(int) $row->ID]);

        return;
    }
    $wpdb->pdo->exec("UPDATE wp_posts SET post_status = 'publish' WHERE ID = ".(int) $row->ID);
}

require $argv[1].'/includes/class-moxdop-connector-missed-schedule.php';

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_date TEXT, post_date_gmt TEXT)');
$GLOBALS['wpdb'] = new FakeWpdb($pdo);

$gmt = fn (int $seconds) => gmdate('Y-m-d H:i:s', time() + $seconds);
$local = fn (int $seconds) => gmdate('Y-m-d H:i:s', time() + $seconds + 3 * 3600);
$add = function (int $id, string $status, ?int $seconds, string $type = 'post') use ($pdo, $gmt, $local) {
    $statement = $pdo->prepare('INSERT INTO wp_posts VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$id, $type, $status, $seconds === null ? '0000-00-00 00:00:00' : $local($seconds), $seconds === null ? '0000-00-00 00:00:00' : $gmt($seconds)]);
};

$add(101, 'future', -7200);
$add(102, 'future', -1800, 'page');
$add(103, 'future', 2 * 86400);
$add(104, 'future', 3 * 86400);
$GLOBALS['cron'][] = ['time' => strtotime($gmt(3 * 86400).' GMT'), 'hook' => 'publish_future_post', 'args' => [104]];
$add(105, 'draft', -7200);
$add(106, 'publish', -86400);
$add(107, 'future', null);
$add(108, 'future', -10 * 86400);
$add(109, 'future', -3600, 'eski_tur');

$schedule = new MoxDOP_Connector_Missed_Schedule;
$schedule->register();
$dates = $pdo->query('SELECT ID, post_date FROM wp_posts')->fetchAll(PDO::FETCH_KEY_PAIR);
$first = $schedule->run();
$option = $GLOBALS['options'];
$writesFirst = $GLOBALS['option_writes'];
$second = $schedule->run();
$optionSecond = $GLOBALS['options'];
$writesSecond = $GLOBALS['option_writes'];
$after = $pdo->query('SELECT ID, post_status FROM wp_posts')->fetchAll(PDO::FETCH_KEY_PAIR);
$datesAfter = $pdo->query('SELECT ID, post_date FROM wp_posts')->fetchAll(PDO::FETCH_KEY_PAIR);
$cronAfter = array_map(fn ($e) => ['post' => $e['args'][0], 'at' => gmdate('Y-m-d H:i:s', $e['time'])], $GLOBALS['cron']);

for ($id = 201; $id <= 225; $id++) {
    $add($id, 'future', -600 - $id);
}
$bulkFirst = $schedule->run();
$bulkSecond = $schedule->run();

echo json_encode([
    'actions' => $GLOBALS['actions'],
    'first' => $first,
    'second' => $second,
    'option_after_first' => $option,
    'option_after_second' => $optionSecond,
    'option_writes' => [$writesFirst, $writesSecond],
    'status' => $after,
    'dates_kept' => $dates === $datesAfter,
    'cron' => $cronAfter,
    'expected_103_at' => $gmt(2 * 86400),
    'bulk' => [count($bulkFirst['opened']), count($bulkSecond['opened'])],
]);
