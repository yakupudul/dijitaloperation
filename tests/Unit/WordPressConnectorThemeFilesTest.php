<?php

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Connector 1.42.2 (2026-12-28): one theme file written over the connection switched PHP's code cache off for the whole
 * site, a live site answered 503 for a minute or more, and the request that was cut off meanwhile left no log entry.
 */
final class WordPressConnectorThemeFilesTest extends TestCase
{
    private const PLUGIN = __DIR__.'/../../connectors/wordpress/moxdop-connector';

    /** @var array<string, mixed>|null */
    private static ?array $run = null;

    /** @return array<string, mixed> what the site looked like during and after a change, its undo and a change that broke it */
    private function siteRun(): array
    {
        if (self::$run === null) {
            $site = sys_get_temp_dir().'/moxdop-theme-write-'.bin2hex(random_bytes(6));
            mkdir($site);
            try {
                $php = [PHP_BINARY, '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=0', '-d', 'opcache.file_update_protection=0'];
                self::$run = json_decode((new Process([...$php, dirname(__DIR__).'/Support/connector-theme-write.php', realpath($site), realpath(self::PLUGIN)]))->mustRun()->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            } finally {
                (new Filesystem)->deleteDirectory($site);
            }
        }

        return self::$run;
    }

    #[Test]
    public function only_the_files_that_changed_leave_the_code_cache(): void
    {
        ['before' => $before, 'check' => $check, 'after' => $after] = $this->siteRun()['change'];
        if (! $before['cache_on']) {
            $this->markTestSkipped('This PHP has no OPcache.');
        }

        $this->assertSame([true, true, true], array_column($before['files'], 'cached'));
        $this->assertSame([true, false, false], array_column($check['files'], 'cached'), 'the other file stays compiled while the pages are checked');
        $this->assertSame(['functions', 'second', null], array_column($check['files'], 'returns'), 'the new file is used at once');
        foreach ([$check, $after] as $state) {
            $this->assertTrue($state['cache_on']);
            $this->assertFalse($state['restart_pending']);
        }
    }

    #[Test]
    public function the_log_entry_and_its_undo_number_are_there_before_the_site_check(): void
    {
        $run = $this->siteRun();
        $change = $run['change']['result']['change_id'];

        $this->assertSame([], $run['change']['before']['log']);
        $this->assertSame([$change], array_column($run['change']['check']['log'], 'change_id'), 'a request cut off during the check can still be undone');
        $this->assertSame('Tema klinik: 1 dosya yazıldı, 1 silindi', $run['change']['check']['log'][0]['summary']);
        $this->assertCount(1, $run['change']['after']['log'], 'the change is logged once');

        $this->assertTrue($run['undo']['result']['ok']);
        $this->assertSame(['functions', 'first', 'here'], array_column($run['undo']['after']['files'], 'returns'));
        $this->assertArrayHasKey('undone_at', $run['undo']['after']['log'][0]);
    }

    #[Test]
    public function a_change_that_breaks_the_site_is_put_back_and_its_log_entry_says_so(): void
    {
        $broken = $this->siteRun()['broken'];

        $this->assertSame(['error' => 'broke'], $broken['result']);
        $this->assertSame('broken', $broken['check']['files']['inc/changed.php']['returns']);
        $this->assertSame('first', $broken['after']['files']['inc/changed.php']['returns']);
        $this->assertCount(2, $broken['after']['log']);
        $this->assertArrayHasKey('undone_at', $broken['after']['log'][0]);
    }

    #[Test]
    public function no_part_of_the_plugin_empties_the_whole_code_cache(): void
    {
        $found = [];
        foreach ((new Filesystem)->allFiles(self::PLUGIN) as $file) {
            foreach ($file->getExtension() === 'php' ? token_get_all($file->getContents()) : [] as $token) {
                if (is_array($token) && ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) && stripos($token[1], 'opcache_reset') !== false) {
                    $found[] = $file->getFilename().':'.$token[2];
                }
            }
        }

        $this->assertSame([], $found);
    }
}
