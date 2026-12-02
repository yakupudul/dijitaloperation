<?php

namespace Tests\Feature;

use App\Models\DigitalAsset;
use App\Services\Site\LiveQuestionMarks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class LiveQuestionMarksTest extends TestCase
{
    use RefreshDatabase;

    private int $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = (int) DigitalAsset::factory()->create(['type' => 'website', 'domain' => 'brand.example.com', 'primary_url' => 'https://brand.example.com/'])->id;
    }

    /** @var list<array{string, array<string, mixed>}> */
    private array $calls = [];

    /** @param array<int, array<string, mixed>> $posts */
    private function sweeper(array $items, array $posts): LiveQuestionMarks
    {
        $this->calls = [];

        return app(LiveQuestionMarks::class)->usingTool(function (int $site, string $tool, array $args) use ($items, $posts): array {
            $this->calls[] = [$tool, $args];

            return match ($tool) {
                'list_content' => ['items' => $items, 'pages' => 1],
                'get_content' => $posts[$args['id']] ?? [],
                default => ['ok' => true],
            };
        });
    }

    public function test_it_puts_the_mark_back_on_title_seo_title_and_headings(): void
    {
        Cache::flush();
        $source = "Giriş metni.\r\n<h2>Genital siğil kendiliğinden geçer mi</h2>\r\nMetin.\r\n<h2>Miyom cinsel hayatı hangi yollarla etkiler</h2>\r\n<h2>Tedavi seçenekleri</h2>\r\n<h3>Muayene nasıl geçer?</h3>";
        $items = [['id' => 12751, 'type' => 'post', 'builder' => 'classic', 'modified' => '2026-11-03 01:38:43', 'language' => null,
            'title' => 'Genital siğile ne iyi gelir, evde neler yapılmamalı', 'seo_title' => 'Regl Döneminde Ağrı Kesici Kısırlık Yapar mı']];
        $sweeper = $this->sweeper($items, [12751 => ['editable' => true, 'source' => $source]]);

        $done = $sweeper->sweep($this->site);

        $this->assertSame(1, $done['fixed']);
        $this->assertSame(4, $done['lines']);
        $update = collect($this->calls)->firstWhere(0, 'update_content')[1];
        $this->assertSame('Genital siğile ne iyi gelir, evde neler yapılmamalı?', $update['title']);
        $this->assertStringContainsString('<h2>Genital siğil kendiliğinden geçer mi?</h2>', $update['content']);
        $this->assertStringContainsString('<h2>Miyom cinsel hayatı hangi yollarla etkiler?</h2>', $update['content']);
        $this->assertStringContainsString('<h2>Tedavi seçenekleri</h2>', $update['content']);
        $this->assertStringContainsString('<h3>Muayene nasıl geçer?</h3>', $update['content']);
        $this->assertStringContainsString("Giriş metni.\r\n", $update['content']);
        $seo = collect($this->calls)->firstWhere(0, 'update_seo')[1];
        $this->assertSame('Regl Döneminde Ağrı Kesici Kısırlık Yapar mı?', $seo['seo_title']);
    }

    public function test_a_clean_post_is_not_written_and_not_read_again_until_it_changes(): void
    {
        Cache::flush();
        $items = [['id' => 5, 'type' => 'post', 'builder' => 'classic', 'modified' => '2026-12-01 10:00:00',
            'title' => 'Spiral varken adet kaç gün gecikebilir?', 'seo_title' => 'Spiral varken adet kaç gün gecikebilir?']];
        $posts = [5 => ['editable' => true, 'source' => '<h2>Kaç günlük gecikme beklenebilir?</h2><h2>Sonuç</h2>']];

        $first = $this->sweeper($items, $posts)->sweep($this->site);
        $this->assertSame(0, $first['fixed']);
        $this->assertNotContains('update_content', array_column($this->calls, 0));

        $second = $this->sweeper($items, $posts)->sweep($this->site);
        $this->assertSame(0, $second['checked']);
        $this->assertNotContains('get_content', array_column($this->calls, 0));
    }

    public function test_english_posts_are_left_alone(): void
    {
        $items = [['id' => 9, 'type' => 'post', 'builder' => 'classic', 'modified' => 'z', 'language' => 'en', 'title' => 'How the results emerge', 'seo_title' => '']];
        $done = $this->sweeper($items, [9 => ['editable' => true, 'source' => '<h2>What spider web aesthetics is, in brief</h2>']])->sweep($this->site);

        $this->assertSame(0, $done['fixed']);
        $this->assertNotContains('update_content', array_column($this->calls, 0));
    }

    public function test_dry_run_and_builder_pages_write_nothing(): void
    {
        Cache::flush();
        $items = [
            ['id' => 7, 'type' => 'page', 'builder' => 'elementor', 'modified' => 'x', 'title' => 'Neden biz', 'seo_title' => ''],
            ['id' => 8, 'type' => 'post', 'builder' => 'classic', 'modified' => 'y', 'title' => 'Kist tekrar oluşur mu', 'seo_title' => ''],
        ];
        $done = $this->sweeper($items, [8 => ['editable' => true, 'source' => '<h2>Ne zaman başvurulur</h2>']])->sweep($this->site, true);

        $this->assertSame(1, $done['fixed']);
        $this->assertSame(['Kist tekrar oluşur mu', 'Ne zaman başvurulur'], $done['posts'][0]['lines']);
        $this->assertSame(['list_content', 'get_content'], array_column($this->calls, 0));
    }
}
