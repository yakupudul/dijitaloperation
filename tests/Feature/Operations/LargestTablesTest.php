<?php

namespace Tests\Feature\Operations;

use App\Services\Operations\ServerStatusReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LargestTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_partitions_are_counted_under_their_parent_table(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->assertSame([], app(ServerStatusReader::class)->largestTables(), 'PostgreSQL only');

            return;
        }
        $tables = app(ServerStatusReader::class)->largestTables(500);
        $names = array_column($tables, 'table');

        $this->assertSame(count($names), count(array_unique($names)));
        $this->assertSame([], preg_grep('/^gsc_f_query_page_\d{4}/', $names), 'monthly partitions roll up into gsc_f_query_page');
        $this->assertContains('users', $names);
        $this->assertContains('gsc_f_query_page', $names);
        $this->assertSame(array_column($tables, 'bytes'), collect($tables)->sortByDesc('bytes')->pluck('bytes')->all());
    }

    public function test_disk_breakdown_lists_folder_sizes_largest_first(): void
    {
        $this->assertSame([], app(ServerStatusReader::class)->diskBreakdown(), 'a web read never runs du itself');
        app(ServerStatusReader::class)->measureDisk();
        $breakdown = app(ServerStatusReader::class)->diskBreakdown();

        $this->assertContains(storage_path(), array_column($breakdown, 'path'));
        $this->assertSame(array_column($breakdown, 'bytes'), collect($breakdown)->sortByDesc('bytes')->pluck('bytes')->all());
    }

    public function test_tuning_facts_name_the_drivers_and_php_limits(): void
    {
        $facts = app(ServerStatusReader::class)->tuningFacts();

        $this->assertSame(config('cache.default'), $facts['drivers']['cache']);
        $this->assertArrayHasKey('memory_limit', $facts['php']);
        $this->assertArrayHasKey('opcache', $facts);
    }

    public function test_scan_hotspots_are_ordered_by_what_was_read_since_yesterday(): void
    {
        $row = fn (string $table, int $scans, int $read): array => ['table' => $table, 'seq_scans' => $scans, 'seq_rows_read' => $read, 'index_scans' => 10, 'rows' => 9000];
        $this->travelTo('2026-12-01 09:00:00');
        $first = ServerStatusReader::withRecent([$row('fixed_long_ago', 900, 800000), $row('busy_now', 10, 5000)], 15);
        $this->assertSame('fixed_long_ago', $first[0]['table'], 'without a baseline the lifetime counter decides');

        $this->travelTo('2026-12-02 09:00:00');
        $next = ServerStatusReader::withRecent([$row('fixed_long_ago', 900, 800000), $row('busy_now', 60, 95000)], 15);
        $this->assertSame('busy_now', $next[0]['table']);
        $this->assertSame(['seq_scans' => 50, 'seq_rows_read' => 90000], array_intersect_key($next[0]['recent'], ['seq_scans' => 1, 'seq_rows_read' => 1]));
        $this->assertSame(0, $next[1]['recent']['seq_rows_read']);
    }
}
