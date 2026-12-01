<?php

namespace App\Services\Operations;

use App\Support\SchemaState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Sunucu ve yazılım sağlığı (yakup, 2026-10-12: "sistemimizin yazılım sağlığı da gösterilsin, sunucudaki bellek
 * durumu da görünsün, kaç GB dolu boş"): memory, swap, disks, processor load and uptime of the server the app runs
 * on, and the software's own state (release, automatic deploy, errors and failed jobs of the last 24 hours, pending
 * migrations, scheduler and workers, debug mode, caches, database size). Reads only; cached for a minute.
 *
 * Each software line carries a tone: ok (green), look (amber), critical (red) or info (gray).
 */
final class ServerStatusReader
{
    /** Shares of used memory / disk where a line turns amber and red. */
    private const float LOOK_SHARE = 0.80;

    private const float CRITICAL_SHARE = 0.90;

    private const string DISK_BREAKDOWN_KEY = 'server-status:disk-breakdown';

    private const string STORAGE_DETAIL_KEY = 'server-status:storage-detail:v2';

    public function __construct(private readonly StorageGuard $storage) {}

    /**
     * @return array{server: array<string, mixed>, software: list<array{label: string, value: string, tone: string}>}
     */
    public function read(): array
    {
        return Cache::remember('server-status:read', 60, fn (): array => ['server' => $this->server(), 'software' => $this->software()]);
    }

    /** @return array<string, mixed> */
    public function server(): array
    {
        $memory = self::parseMeminfo($this->file('/proc/meminfo'));
        $cores = max(1, (int) preg_match_all('/^processor\s*:/m', $this->file('/proc/cpuinfo')));
        $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: null) : null;
        $uptime = (float) strtok($this->file('/proc/uptime') ?: '0', ' ');

        return [
            'memory' => $memory['total'] > 0 ? $this->usage($memory['total'], $memory['available']) : null,
            'swap' => $memory['swap_total'] > 0 ? $this->usage($memory['swap_total'], $memory['swap_free']) : null,
            'disks' => $this->disks(),
            'cpu' => $load === null ? null : [
                'cores' => $cores,
                'load' => array_map(fn (float $l): float => round($l, 2), array_slice($load, 0, 3)),
                'tone' => $this->tone($load[1] / $cores, 1.0, 1.5),
            ],
            'uptime_days' => $uptime > 0 ? round($uptime / 86400, 1) : null,
        ];
    }

    /**
     * Total, used and free bytes of /proc/meminfo (used = total − available, as the kernel counts reclaimable cache free).
     *
     * @return array{total: int, available: int, swap_total: int, swap_free: int}
     */
    public static function parseMeminfo(string $meminfo): array
    {
        $values = [];
        foreach (preg_split('/\R/', $meminfo) ?: [] as $line) {
            if (preg_match('/^(\w+):\s+(\d+)\s*kB/', $line, $m) === 1) {
                $values[$m[1]] = (int) $m[2] * 1024;
            }
        }

        return [
            'total' => $values['MemTotal'] ?? 0,
            'available' => $values['MemAvailable'] ?? (($values['MemFree'] ?? 0) + ($values['Cached'] ?? 0) + ($values['Buffers'] ?? 0)),
            'swap_total' => $values['SwapTotal'] ?? 0,
            'swap_free' => $values['SwapFree'] ?? 0,
        ];
    }

    /** @return list<array{label: string, total: float, used: float, free: float, share: float, tone: string}> */
    private function disks(): array
    {
        $out = [];
        $app = ['free' => (float) (@disk_free_space(base_path()) ?: 0), 'total' => (float) (@disk_total_space(base_path()) ?: 0)];
        if ($app['total'] > 0) {
            $out[] = ['label' => 'Uygulama diski'] + $this->usage($app['total'], $app['free']);
        }
        $db = $this->storage->disk();
        // The database usually lives on the same disk: show it once.
        if ($db['total_bytes'] > 0 && ($app['total'] <= 0 || abs($db['total_bytes'] - $app['total']) > 1e6)) {
            $out[] = ['label' => 'Veritabanı diski'] + $this->usage($db['total_bytes'], $db['free_bytes']);
        }

        return $out;
    }

    /** @return array{total: float, used: float, free: float, share: float, tone: string} */
    private function usage(float $total, float $free): array
    {
        $used = max(0.0, $total - $free);
        $share = $total > 0 ? $used / $total : 0.0;

        return ['total' => $total, 'used' => $used, 'free' => $free, 'share' => $share, 'tone' => $this->tone($share, self::LOOK_SHARE, self::CRITICAL_SHARE)];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    public function software(): array
    {
        $lines = [];
        foreach (['release', 'autoDeploy', 'errors', 'failedJobs', 'migrations', 'scheduler', 'runtime', 'database'] as $check) {
            try {
                array_push($lines, ...$this->{$check}());
            } catch (Throwable) {
                $lines[] = ['label' => $check, 'value' => 'okunamadı', 'tone' => 'look'];
            }
        }

        return $lines;
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function release(): array
    {
        $release = ReleaseInfo::current();
        $when = $release['deployed_at'] !== null ? ' · '.Carbon::parse($release['deployed_at'])->timezone('Europe/Istanbul')->format('d.m.Y H:i') : '';

        return [['label' => 'Canlı sürüm', 'value' => ($release['sha'] !== null ? substr($release['sha'], 0, 8) : 'bilinmiyor').$when, 'tone' => $release['sha'] !== null ? 'info' : 'look']];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function autoDeploy(): array
    {
        $status = AutoDeployStatus::current();
        if ($status === null) {
            return [];
        }

        return [['label' => 'Otomatik deploy', 'value' => $status['label'].($status['sha'] !== '' ? ' · '.substr($status['sha'], 0, 8) : ''), 'tone' => $status['problem'] ? 'critical' : 'ok']];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function errors(): array
    {
        if (! SchemaState::hasTable('app_error_groups')) {
            return [];
        }
        $groups = DB::table('app_error_groups')->where('last_seen_at', '>=', now()->subDay())->count();
        $release = ReleaseInfo::current()['sha'];
        $sinceRelease = $release !== null ? DB::table('app_error_groups')->where('last_seen_at', '>=', now()->subDay())->where('last_release', 'like', substr($release, 0, 12).'%')->count() : null;

        return [['label' => 'Uygulama hataları (24 saat)', 'value' => $groups === 0 ? 'yok' : $groups.' farklı hata'.($sinceRelease !== null ? ', '.$sinceRelease.' tanesi bu sürümde' : ''),
            'tone' => $groups === 0 ? 'ok' : ($sinceRelease ? 'critical' : 'look')]];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function failedJobs(): array
    {
        if (! SchemaState::hasTable('failed_jobs')) {
            return [];
        }
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return [['label' => 'Başarısız arka plan işleri (24 saat)', 'value' => $failed === 0 ? 'yok' : $failed.' iş', 'tone' => $failed === 0 ? 'ok' : ($failed > 20 ? 'critical' : 'look')]];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function migrations(): array
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return [['label' => 'Veritabanı şeması', 'value' => 'migration tablosu yok', 'tone' => 'critical']];
        }
        $files = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
        $pending = count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));

        return [['label' => 'Veritabanı şeması', 'value' => $pending === 0 ? 'güncel' : $pending.' migration bekliyor', 'tone' => $pending === 0 ? 'ok' : 'critical']];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function scheduler(): array
    {
        $health = app(SystemHealthReader::class)->read();
        $silent = array_column(array_filter($health['workers'], fn (array $w): bool => ! $w['ok']), 'name');

        return [
            ['label' => 'Zamanlayıcı', 'value' => $health['scheduler']['last_seen_at'] !== null ? $health['scheduler']['minutes'].' dk önce çalıştı' : 'hiç çalışmamış', 'tone' => $health['scheduler']['ok'] ? 'ok' : 'critical'],
            ['label' => 'Arka plan işçileri', 'value' => $health['workers'] === [] ? 'kayıt yok' : ($silent === [] ? count($health['workers']).' işçi çalışıyor' : 'sessiz: '.implode(', ', $silent)),
                'tone' => $health['workers'] === [] ? 'look' : ($silent === [] ? 'ok' : 'critical')],
        ];
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function runtime(): array
    {
        $production = app()->environment('production', 'staging');
        $cached = app()->configurationIsCached() && app()->routesAreCached();

        return [
            ['label' => 'PHP · Laravel', 'value' => PHP_VERSION.' · '.app()->version(), 'tone' => 'info'],
            ['label' => 'Hata ayıklama modu', 'value' => config('app.debug') ? 'açık' : 'kapalı', 'tone' => config('app.debug') && $production ? 'critical' : 'ok'],
            ['label' => 'Ayar ve adres önbelleği', 'value' => $cached ? 'hazır' : 'yok', 'tone' => $cached || ! $production ? 'ok' : 'look'],
        ];
    }

    /**
     * The biggest tables of the PostgreSQL schema with their indexes and partitions counted under the parent (a compact
     * fact table is one row, not one per month), to see what fills the disk. Empty on other drivers.
     *
     * @return list<array{table: string, bytes: int, size: string}>
     */
    public function largestTables(int $limit = 12): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }
        // rows / dead_rows are PostgreSQL's own estimates (reltuples, n_dead_tup): many dead rows next to the live ones
        // means the table holds deleted rows' space that autovacuum has not given back yet (bloat).
        $rows = DB::select("select coalesce(p.relname, c.relname) as name, sum(pg_total_relation_size(c.oid))::bigint as bytes,
                sum(pg_indexes_size(c.oid))::bigint as index_bytes, sum(greatest(c.reltuples, 0))::bigint as row_estimate,
                sum(coalesce(s.n_dead_tup, 0))::bigint as dead_rows, max(greatest(s.last_autovacuum, s.last_vacuum)) as vacuumed_at
            from pg_class c join pg_namespace n on n.oid = c.relnamespace
            left join pg_inherits i on i.inhrelid = c.oid left join pg_class p on p.oid = i.inhparent
            left join pg_stat_user_tables s on s.relid = c.oid
            where n.nspname = current_schema() and c.relkind in ('r', 'm')
            group by 1 order by 2 desc limit ?", [$limit]);

        return array_map(fn (object $row): array => [
            'table' => (string) $row->name,
            'bytes' => (int) $row->bytes,
            'size' => self::gb((float) $row->bytes),
            'index_size' => self::gb((float) ($row->index_bytes ?? 0)),
            'rows' => (int) ($row->row_estimate ?? 0),
            'dead_rows' => (int) ($row->dead_rows ?? 0),
            'vacuumed_at' => $row->vacuumed_at !== null ? (string) $row->vacuumed_at : null,
        ], $rows);
    }

    /**
     * Where the application disk's space went (bytes per folder, largest first): the database files are not under the
     * app folder, so "disk 80 %, database 17 GB" leaves the rest unexplained without this. du with a time limit; folders
     * it cannot read are left out. Measured by the scheduler four times a day, hourly on a nearly full disk (measureDisk); a web request only reads the result,
     * so du never holds a page past nginx's 60 s.
     *
     * @return list<array{path: string, bytes: int, size: string}>
     */
    public function diskBreakdown(): array
    {
        return (array) Cache::get(self::DISK_BREAKDOWN_KEY, []);
    }

    /** @return list<array{path: string, bytes: int, size: string}> */
    public function measureDisk(): array
    {
        $breakdown = (function (): array {
            $paths = array_values(array_filter([
                base_path(), storage_path(), storage_path('app'), storage_path('logs'), storage_path('framework'),
                (string) config('moxdop-backup.directory'), (string) config('moxdop-backup.temp_directory'),
                ...(glob(storage_path('app').'/*', GLOB_ONLYDIR) ?: []),
                base_path('vendor'), base_path('node_modules'), base_path('.git'), '/var/log', '/tmp',
            ], fn (string $path): bool => $path !== '' && is_dir($path)));
            $out = [];
            $deadline = microtime(true) + 90;
            foreach (array_unique($paths) as $path) {
                // One du per folder: given several, du counts a nested folder only under the first one it walked.
                $process = new Process(['du', '-sb', $path]);
                $process->setTimeout(max(1, min(30, $deadline - microtime(true))));
                try {
                    $process->run();
                } catch (Throwable) {
                    continue;
                }
                if (preg_match('/^(\d+)\s/', $process->getOutput(), $m) === 1) {
                    $out[] = ['path' => $path, 'bytes' => (int) $m[1], 'size' => self::gb((float) $m[1])];
                }
                if (microtime(true) >= $deadline) {
                    break;
                }
            }
            usort($out, fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

            return $out;
        })();
        Cache::put(self::DISK_BREAKDOWN_KEY, $breakdown, now()->addHours(13));

        return $breakdown;
    }

    /** @return array<string, mixed> */
    public function storageDetail(): array
    {
        return (array) Cache::get(self::STORAGE_DETAIL_KEY, []);
    }

    /**
     * What fills the biggest data stores (measured nightly, never in a web request): link edges per site and by age,
     * WordPress object copies by type, raw copies by data set and age. Read through MCP system-health.
     *
     * @return array<string, mixed>
     */
    public function measureStorage(): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }
        $detail = ['at' => now()->toIso8601String()];
        $read = function (string $key, callable $query) use (&$detail): void {
            try {
                $detail[$key] = $query();
            } catch (Throwable $exception) {
                $detail[$key.'_error'] = mb_substr($exception->getMessage(), 0, 200);
            }
        };
        $read('link_edges_by_site', fn (): array => array_map(fn (object $r): array => (array) $r, DB::select(
            "select digital_asset_id as site, count(*) as edges, count(distinct source_url) as pages,
                count(*) filter (where observed_at < now() - interval '30 days') as older_30d, min(observed_at)::date::text as oldest
            from website_link_edge group by 1 order by 2 desc limit 15")));
        // Why the biggest site holds so many edges: several observations of one page left behind, or a few pages with
        // thousands of links (a listing / sitemap page), or one block repeated on every page.
        $top = (int) ($detail['link_edges_by_site'][0]['site'] ?? 0);
        $read('link_edges_top_site', fn (): array => $top === 0 ? [] : [
            'site' => $top,
            'page_observations' => (int) DB::selectOne('select count(*) as n from (select distinct source_url, observed_at from website_link_edge where digital_asset_id = ?) x', [$top])->n,
            'internal' => (int) DB::selectOne('select count(*) as n from website_link_edge where digital_asset_id = ? and is_internal', [$top])->n,
            'top_sources' => array_map(fn (object $r): array => (array) $r, DB::select('select source_url, count(*) as edges, count(distinct observed_at) as observations
                from website_link_edge where digital_asset_id = ? group by 1 order by 2 desc limit 8', [$top])),
            'top_targets' => array_map(fn (object $r): array => (array) $r, DB::select('select normalized_target_url as target, left(coalesce(anchor_text, \'\'), 60) as anchor, count(*) as edges
                from website_link_edge where digital_asset_id = ? group by 1, 2 order by 3 desc limit 12', [$top])),
        ]);
        $read('cms_versions', fn (): array => array_map(fn (object $r): array => (array) $r, DB::select(
            'select digital_asset_id as site, count(*) as rows, count(distinct (object_type, object_id)) as objects
            from website_cms_object_snapshot group by 1 order by 2 desc limit 8')));
        $read('cms_objects_by_type', fn (): array => array_map(fn (object $r): array => (array) $r, DB::select(
            'select object_type, count(*) as objects from website_cms_object_snapshot group by 1 order by 2 desc limit 15')));
        $read('raw_copies', fn (): array => array_map(fn (object $r): array => (array) $r, DB::select(
            "select dataset_id, count(*) as objects, sum(byte_size)::bigint as bytes,
                count(*) filter (where captured_at < now() - interval '14 days') as older_14d
            from raw_ingestion_objects group by 1 order by 3 desc nulls last limit 15")));
        Cache::put(self::STORAGE_DETAIL_KEY, $detail, now()->addDays(2));

        return $detail;
    }

    /**
     * Tables PostgreSQL reads by walking every row (seq scans) far more than through an index: where an index is missing.
     * The counters run since the statistics were last reset, so a table fixed weeks ago still tops the list; `recent`
     * is what was read since the day's first look (kept for two days), and the list is ordered by it once it is known.
     *
     * @return list<array{table: string, seq_scans: int, seq_rows_read: int, index_scans: int, rows: int, recent: ?array{since: string, seq_scans: int, seq_rows_read: int}}>
     */
    public function scanHotspots(int $limit = 15): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }
        $rows = DB::select('select relname, seq_scan, seq_tup_read, coalesce(idx_scan, 0) as idx_scan, n_live_tup from pg_stat_user_tables where n_live_tup > 5000');

        return self::withRecent(array_map(fn (object $r): array => [
            'table' => (string) $r->relname, 'seq_scans' => (int) $r->seq_scan, 'seq_rows_read' => (int) $r->seq_tup_read,
            'index_scans' => (int) $r->idx_scan, 'rows' => (int) $r->n_live_tup,
        ], $rows), $limit);
    }

    /**
     * @param  list<array{table: string, seq_scans: int, seq_rows_read: int, index_scans: int, rows: int}>  $rows
     * @return list<array<string, mixed>>
     */
    public static function withRecent(array $rows, int $limit): array
    {
        $today = now('Europe/Istanbul')->toDateString();
        $counters = collect($rows)->mapWithKeys(fn (array $r): array => [$r['table'] => [$r['seq_scans'], $r['seq_rows_read']]])->all();
        Cache::add('scan-hotspots:'.$today, ['at' => now()->toIso8601String(), 'tables' => $counters], now()->addDays(2));
        $base = Cache::get('scan-hotspots:'.now('Europe/Istanbul')->subDay()->toDateString()) ?? Cache::get('scan-hotspots:'.$today);
        $rows = array_map(function (array $r) use ($base): array {
            $was = $base['tables'][$r['table']] ?? null;
            // Smaller than the baseline = the statistics were reset in between; nothing can be said.
            $r['recent'] = $was !== null && $r['seq_rows_read'] >= $was[1] && ($base['at'] ?? null) !== null
                ? ['since' => (string) $base['at'], 'seq_scans' => $r['seq_scans'] - $was[0], 'seq_rows_read' => $r['seq_rows_read'] - $was[1]] : null;

            return $r;
        }, $rows);
        $recent = collect($rows)->sum(fn (array $r): int => (int) ($r['recent']['seq_rows_read'] ?? 0)) > 0;
        usort($rows, fn (array $a, array $b): int => $recent
            ? [(int) ($b['recent']['seq_rows_read'] ?? 0), $b['seq_rows_read']] <=> [(int) ($a['recent']['seq_rows_read'] ?? 0), $a['seq_rows_read']]
            : $b['seq_rows_read'] <=> $a['seq_rows_read']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * The runtime settings that decide how much the server can carry at once (read only, for tuning decisions): cache /
     * session / queue drivers, PHP limits and OPcache as the serving process sees them, the PHP-FPM pool, PostgreSQL
     * memory settings and connections, Redis memory policy.
     *
     * @return array<string, mixed>
     */
    public function tuningFacts(): array
    {
        $facts = [
            'drivers' => ['cache' => config('cache.default'), 'session' => config('session.driver'), 'queue' => config('queue.default')],
            'php' => [
                'version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'memory_limit' => ini_get('memory_limit'),
                'max_execution_time' => ini_get('max_execution_time'), 'realpath_cache_size' => ini_get('realpath_cache_size'),
            ],
        ];
        try {
            $opcache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
            $facts['opcache'] = is_array($opcache) ? [
                'enabled' => (bool) ($opcache['opcache_enabled'] ?? false),
                'memory_used_mb' => round((float) ($opcache['memory_usage']['used_memory'] ?? 0) / 1048576),
                'memory_free_mb' => round((float) ($opcache['memory_usage']['free_memory'] ?? 0) / 1048576),
                'cached_scripts' => (int) ($opcache['opcache_statistics']['num_cached_scripts'] ?? 0),
                'max_files' => (int) ini_get('opcache.max_accelerated_files'),
                'hit_rate' => round((float) ($opcache['opcache_statistics']['opcache_hit_rate'] ?? 0), 1),
                'validate_timestamps' => ini_get('opcache.validate_timestamps'),
                'jit' => ini_get('opcache.jit'),
            ] : ['enabled' => false];
        } catch (Throwable) {
            $facts['opcache'] = null;
        }
        $pools = [];
        foreach (glob('/etc/php/*/fpm/pool.d/*.conf') ?: [] as $file) {
            preg_match_all('/^\s*(pm(?:\.[a-z_]+)?|request_terminate_timeout|php_admin_value\[memory_limit\])\s*=\s*(.+)$/m', $this->file($file), $m, PREG_SET_ORDER);
            $pools[$file] = collect($m)->mapWithKeys(fn (array $row): array => [$row[1] => trim($row[2])])->all();
        }
        $facts['fpm_pools'] = $pools;
        // What deploy/staging/tune-server.sh found and did on the last deploy.
        $facts['tuning_report'] = json_decode($this->file(storage_path('app/server-tuning.json')), true);
        if (DB::getDriverName() === 'pgsql') {
            try {
                $names = ['shared_buffers', 'work_mem', 'maintenance_work_mem', 'effective_cache_size', 'max_connections', 'random_page_cost',
                    'autovacuum_vacuum_scale_factor', 'autovacuum_max_workers', 'max_wal_size', 'checkpoint_completion_target', 'jit'];
                $facts['postgres'] = collect(DB::select('select name, setting, unit from pg_settings where name in ('.implode(',', array_fill(0, count($names), '?')).')', $names))
                    ->mapWithKeys(fn (object $row): array => [$row->name => $row->setting.($row->unit !== null ? ' '.$row->unit : '')])->all();
                $facts['postgres']['connections_now'] = (int) (DB::selectOne('select count(*) as n from pg_stat_activity')->n ?? 0);
                $facts['postgres']['version'] = (string) (DB::selectOne('show server_version')->server_version ?? '');
            } catch (Throwable $exception) {
                $facts['postgres'] = ['error' => mb_substr($exception->getMessage(), 0, 160)];
            }
        }
        try {
            $info = Redis::connection()->info('memory');
            $facts['redis'] = [
                'used' => self::gb((float) ($info['used_memory'] ?? $info['Memory']['used_memory'] ?? 0)),
                'maxmemory' => (string) ($info['maxmemory'] ?? $info['Memory']['maxmemory'] ?? ''),
                'policy' => (string) ($info['maxmemory_policy'] ?? $info['Memory']['maxmemory_policy'] ?? ''),
            ];
        } catch (Throwable) {
            $facts['redis'] = null;
        }

        return $facts;
    }

    /** @return list<array{label: string, value: string, tone: string}> */
    private function database(): array
    {
        $out = [];
        if (DB::getDriverName() === 'pgsql') {
            $bytes = (float) (DB::selectOne('select pg_database_size(current_database()) as b')->b ?? 0);
            $out[] = ['label' => 'Veritabanı boyutu', 'value' => self::gb($bytes), 'tone' => 'info'];
        }
        if (config('queue.default') === 'redis' || config('cache.default') === 'redis') {
            try {
                $info = Redis::connection()->info('memory');
                $used = (float) ($info['used_memory'] ?? $info['Memory']['used_memory'] ?? 0);
                $out[] = ['label' => 'Redis belleği', 'value' => self::gb($used), 'tone' => 'info'];
            } catch (Throwable) {
                $out[] = ['label' => 'Redis', 'value' => 'bağlanılamadı', 'tone' => 'critical'];
            }
        }

        return $out;
    }

    /** "12,4 GB" (below 1 GB in MB). */
    public static function gb(float $bytes): string
    {
        return $bytes >= 1e9 ? number_format($bytes / 1e9, 1, ',', '.').' GB' : number_format($bytes / 1e6, 0, ',', '.').' MB';
    }

    private function tone(float $value, float $look, float $critical): string
    {
        return $value >= $critical ? 'critical' : ($value >= $look ? 'look' : 'ok');
    }

    private function file(string $path): string
    {
        return is_readable($path) ? (string) @file_get_contents($path) : '';
    }
}
