<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Connector 1.42.3 (2026-12-30): on several serviced sites WordPress had lost the event that opens a scheduled post, so
 * posts dated 10:00 stayed scheduled and nothing told anyone. The connector's 15-minute run now opens what became due
 * within the last week and gives an upcoming scheduled post its event back. Also tried on a real WordPress 7.2 site.
 */
final class WordPressConnectorMissedScheduleTest extends TestCase
{
    private const PLUGIN = __DIR__.'/../../connectors/wordpress/moxdop-connector';

    /** @var array<string, mixed>|null */
    private static ?array $run = null;

    /** @return array<string, mixed> */
    private function siteRun(): array
    {
        if (self::$run === null) {
            $process = new Process([PHP_BINARY, dirname(__DIR__).'/Support/connector-missed-schedule.php', realpath(self::PLUGIN)]);
            self::$run = json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }

        return self::$run;
    }

    #[Test]
    public function an_overdue_scheduled_post_opens_with_its_own_date(): void
    {
        $run = $this->siteRun();

        $this->assertSame([101, 102], $run['first']['opened'], 'the oldest first, posts and pages alike');
        $this->assertSame('publish', $run['status'][101]);
        $this->assertSame('publish', $run['status'][102]);
        $this->assertTrue($run['dates_kept'], 'the date the post was given stays');
    }

    #[Test]
    public function an_upcoming_scheduled_post_without_its_event_gets_it_back_once(): void
    {
        $run = $this->siteRun();

        $this->assertSame([103], $run['first']['rearmed']);
        $this->assertSame('future', $run['status'][103]);
        $this->assertContains(['post' => 103, 'at' => $run['expected_103_at']], $run['cron'], 'at the post\'s own time');
        $this->assertCount(1, array_filter($run['cron'], fn (array $event) => $event['post'] === 104), 'an event that is there is not doubled');
        $this->assertSame(['opened' => [], 'rearmed' => [], 'stale' => [108]], $run['second'], 'a second run finds nothing left to do');
    }

    #[Test]
    public function a_post_that_waited_longer_than_a_week_stays_scheduled_and_is_only_listed(): void
    {
        $run = $this->siteRun();

        $this->assertSame('future', $run['status'][108]);
        $this->assertSame([108], $run['first']['stale']);
        $this->assertNotContains(108, array_column($run['cron'], 'post'));
    }

    #[Test]
    public function drafts_published_posts_posts_without_a_date_and_unknown_post_types_are_not_touched(): void
    {
        $run = $this->siteRun();

        $this->assertSame('draft', $run['status'][105]);
        $this->assertSame('publish', $run['status'][106]);
        $this->assertSame('future', $run['status'][107]);
        $this->assertSame('future', $run['status'][109], 'a post type no plugin registers any more');
        $this->assertNotContains(107, array_column($run['cron'], 'post'));
        $this->assertNotContains(109, array_column($run['cron'], 'post'));
    }

    #[Test]
    public function one_run_opens_at_most_twenty_and_the_next_run_the_rest(): void
    {
        $this->assertSame([20, 5], $this->siteRun()['bulk']);
    }

    #[Test]
    public function it_runs_on_the_connectors_own_fifteen_minute_schedule_and_notes_only_runs_that_did_something(): void
    {
        $run = $this->siteRun();

        $this->assertSame([['moxdop_connector_send_events', 'MoxDOP_Connector_Missed_Schedule::run', 5]], $run['actions']);
        $this->assertStringContainsString("const HOOK = 'moxdop_connector_send_events';", (string) file_get_contents(self::PLUGIN.'/includes/class-moxdop-connector-events.php'));
        $last = $run['option_after_first']['moxdop_connector_missed_schedule'];
        $this->assertSame([101, 102], $last['value']['opened']);
        $this->assertSame([103], $last['value']['rearmed']);
        $this->assertSame([108], $last['value']['stale']);
        $this->assertFalse($last['autoload'], 'not read on every page view');
        $this->assertSame([1, 1], $run['option_writes'], 'a run that changes nothing writes nothing');
        $this->assertSame($last, $run['option_after_second']['moxdop_connector_missed_schedule']);

        $plugin = (string) file_get_contents(self::PLUGIN.'/moxdop-connector.php');
        $this->assertStringContainsString("require_once MOXDOP_CONNECTOR_DIR.'includes/class-moxdop-connector-missed-schedule.php';", $plugin);
        $this->assertStringContainsString('(new MoxDOP_Connector_Missed_Schedule)->register();', $plugin);
    }
}
