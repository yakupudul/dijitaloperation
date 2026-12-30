<?php

defined('ABSPATH') || exit;

/**
 * 1.42.3 (2026-12-30): a scheduled post opens only while WordPress still holds its "publish_future_post" event. On
 * several serviced sites that event had dropped out of the cron list (two requests that write the list at the same
 * time keep only one of the changes), so posts dated 10:00 stayed scheduled and nothing reported it: on 30 Dec 2026
 * three blogs and the four language versions of one post did not open, and 29 more posts of January had lost theirs.
 *
 * On the connector's own 15-minute schedule this opens the scheduled posts whose time passed within the last week,
 * exactly as the lost event would have (check_and_publish_future_post keeps the post's date), and gives an upcoming
 * scheduled post its event back when it has none. A post that has waited longer is only listed. It reads posts in
 * status "future" of the registered post types and changes nothing else.
 */
final class MoxDOP_Connector_Missed_Schedule
{
    /** Overdue posts opened in one run, the oldest first; the rest open in the next runs. */
    const LIMIT = 20;

    /** Upcoming scheduled posts whose event one run checks, the soonest first. */
    const AHEAD = 200;

    /**
     * A post whose time passed longer ago than this (seconds, one week) stays scheduled and is only listed: a post that
     * waited unseen that long may no longer be wanted, so whether it opens is for a person to decide.
     */
    const CATCH_UP = 604800;

    const EVENT = 'publish_future_post';

    /** Not autoloaded: what the last run that changed something did (time and post ids), for a look from MoxDOP. */
    const LAST_OPTION = 'moxdop_connector_missed_schedule';

    public function register()
    {
        add_action(MoxDOP_Connector_Events::HOOK, [$this, 'run'], 5);
    }

    /** @return array{opened: int[], rearmed: int[], stale: int[]} */
    public function run()
    {
        $now = time();
        $done = ['opened' => [], 'rearmed' => [], 'stale' => []];

        foreach ($this->scheduled('1970-01-01 00:00:00', gmdate('Y-m-d H:i:s', $now - self::CATCH_UP), self::LIMIT) as $row) {
            $done['stale'][] = (int) $row->ID;
        }
        foreach ($this->scheduled(gmdate('Y-m-d H:i:s', $now - self::CATCH_UP), gmdate('Y-m-d H:i:s', $now), self::LIMIT) as $row) {
            $id = (int) $row->ID;
            check_and_publish_future_post($id);
            if (get_post_status($id) === 'publish') {
                $done['opened'][] = $id;
            }
        }
        foreach ($this->scheduled(gmdate('Y-m-d H:i:s', $now), '9999-12-31 23:59:59', self::AHEAD) as $row) {
            $id = (int) $row->ID;
            $time = strtotime($row->post_date_gmt.' GMT');
            if ($time && wp_next_scheduled(self::EVENT, [$id]) === false) {
                wp_schedule_single_event($time, self::EVENT, [$id]);
                $done['rearmed'][] = $id;
            }
        }

        $last = get_option(self::LAST_OPTION);
        $lastStale = is_array($last) && isset($last['stale']) && is_array($last['stale']) ? $last['stale'] : [];
        if ($done['opened'] !== [] || $done['rearmed'] !== [] || $done['stale'] !== $lastStale) {
            update_option(self::LAST_OPTION, ['at' => gmdate('c', $now)] + $done, false);
        }

        return $done;
    }

    /**
     * Posts in status "future" with a GMT date after $after and up to $until, the soonest first. Only registered post
     * types, so the query stays on the type-status index; a post without a date (all zeros) is never among them.
     *
     * @return object[] rows with ID and post_date_gmt
     */
    private function scheduled($after, $until, $limit)
    {
        global $wpdb;
        $types = array_values(get_post_types());
        if ($types === []) {
            return [];
        }
        $in = implode(', ', array_fill(0, count($types), '%s'));

        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_date_gmt FROM {$wpdb->posts} WHERE post_type IN ($in) AND post_status = 'future' AND post_date_gmt > %s AND post_date_gmt <= %s ORDER BY post_date_gmt ASC, ID ASC LIMIT %d",
            array_merge($types, [$after, $until, (int) $limit])
        ));
    }
}
