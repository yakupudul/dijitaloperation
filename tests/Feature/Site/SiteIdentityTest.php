<?php

namespace Tests\Feature\Site;

use App\Ai\Agents\Site\ContentReviewAgent;
use App\Ai\Agents\Site\WriteArticleAgent;
use App\Livewire\Operator\Portfolio\BrandSettings;
use App\Mcp\Servers\MoxdopServer;
use App\Mcp\Tools\SaveBrandFact;
use App\Models\BrandMemory;
use App\Models\ContentTopic;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\Suggestion;
use App\Services\Compliance\ForbiddenTerms;
use App\Services\ExternalWrites\ArticleDraft;
use App\Services\ExternalWrites\ContentComplianceGate;
use App\Services\ExternalWrites\RedLines;
use App\Services\Mcp\BrandBriefing;
use App\Services\Site\ContentPlanner;
use App\Services\Site\SiteIdentity;
use App\Services\Site\SiteSuggestionTypes;
use App\Services\Work\ContentAutopilot;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Site kimliği (2026-12-29): a brand's second website that speaks as a firm of its own. Its articles, their last check and
 * the send lock follow that site's own lines; the brand's other website stays as it was.
 */
final class SiteIdentityTest extends SiteTestCase
{
    private DigitalAsset $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableAi();
        $this->second = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'name' => 'baskentgulus.com', 'domain' => 'baskentgulus.com', 'primary_url' => 'https://www.baskentgulus.com/']);
        SiteIdentity::write($this->second, ['Yalnız Keçiören için yazar.', '15 dakikalık ilk görüşme yapar.'], ['Panorama', 'Çankaya', 'şubemiz', '30 yıl']);
        BrandMemory::query()->create(['brand_id' => $this->brand->id, 'kind' => 'profile', 'ref_type' => 'manual_notes', 'data' => ['goals' => "Panorama adını duyurmak\nİmplant randevusu", 'constraints' => 'Fiyat yazılmaz']]);
    }

    /** @param  array<string, mixed>  $action */
    private function idea(DigitalAsset $site, string $title, array $action = [], string $status = Suggestion::OPEN): Suggestion
    {
        return Suggestion::query()->create(['brand_id' => $this->brand->id, 'channel' => 'search', 'decision_key' => 'site.content', 'fingerprint' => hash('sha256', $site->id.$title),
            'material_hash' => 'm', 'title' => $title, 'reason' => 'r', 'priority' => 2, 'evidence' => [], 'action_type' => SiteSuggestionTypes::CONTENT, 'target_type' => 'site',
            'target_id' => $site->id, 'status' => $status, 'first_seen_at' => now(), 'last_seen_at' => now(),
            'action' => $action + ['site_id' => $site->id, 'kind' => 'new', 'page_type' => 'blog', 'outline' => ['Süreç', 'Çankaya şubesinde randevu']]]);
    }

    /**
     * @param  list<string>  $answers  the article's html, one per call (the last one repeats)
     * @param  list<array<string, mixed>>  $sent
     */
    private function writer(array $answers, array &$sent): void
    {
        WriteArticleAgent::fake(function (string $prompt) use (&$answers, &$sent): array {
            $sent[] = json_decode(substr($prompt, strlen("DATA_JSON\n")), true);
            $html = count($answers) > 1 ? array_shift($answers) : $answers[0];

            return ['title' => 'İmplant nasıl yapılır', 'slug' => 'implant', 'meta_title' => 'İmplant', 'meta_description' => 'İmplant.', 'excerpt' => 'İmplant.', 'html' => $html];
        });
    }

    public function test_the_writer_gets_the_sites_own_lines_and_a_text_with_a_never_word_is_corrected(): void
    {
        $sent = [];
        $clean = '<h2>Süreç</h2><p>İmplant adım adım yapılır.</p>';
        $this->writer(['<h2>Süreç</h2><p>Panorama Ankara Çankaya şubesinde implant yapar.</p>', $clean], $sent);
        $idea = $this->idea($this->second, 'İmplant nasıl yapılır');

        $this->assertSame('ready', app(ContentPlanner::class)->writeArticle($idea)['status']);

        $input = $sent[0];
        $this->assertSame('baskentgulus.com', $input['brand']['name'], 'the site never says the brand, so the writer does not get its name');
        $this->assertContains('Yalnız Keçiören için yazar.', $input['brand']['house_rules']);
        $this->assertSame(['Panorama', 'Çankaya', 'şubemiz', '30 yıl'], array_slice($input['forbidden'], 0, 4), 'first, so the cut of a long list never drops them');
        $this->assertSame(['Süreç'], $input['plan']['outline']);
        $this->assertSame('İmplant randevusu', $input['notes']['goals'], 'only the line with the name leaves the note');
        $rest = (string) json_encode(array_diff_key($input, ['forbidden' => 1, 'site_pages' => 1]), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Panorama', $rest);
        $this->assertStringNotContainsString('Çankaya', $rest);
        $this->assertCount(2, $sent, 'the text that named the brand was written once more');
        $this->assertEqualsCanonicalizing(['Panorama', 'Çankaya'], collect($sent[1]['fix'])->pluck('phrase')->unique()->values()->all());
        $this->assertStringNotContainsString('Panorama', (string) data_get($idea->fresh()->action, 'article.html'));

        // The brand's own website is told as before.
        $sent = [];
        $this->writer(['<h2>Süreç</h2><p>Panorama Ankara Çankaya şubesinde implant yapar.</p>'], $sent);
        $this->assertSame('ready', app(ContentPlanner::class)->writeArticle($this->idea($this->site, 'İmplant nasıl yapılır'))['status']);
        $this->assertSame('Panorama Ankara', $sent[0]['brand']['name']);
        $this->assertArrayNotHasKey('house_rules', $sent[0]['brand']);
        $this->assertNotContains('Panorama', $sent[0]['forbidden']);
        $this->assertStringContainsString('Çankaya', (string) json_encode($sent[0]['brand'], JSON_UNESCAPED_UNICODE));
    }

    public function test_an_idea_about_something_the_site_never_names_closes_unwritten(): void
    {
        WriteArticleAgent::fake()->preventStrayPrompts();
        $cluster = $this->cluster($this->implant, 'İmplant', ['implant tedavisi']);
        $topic = ContentTopic::query()->create(['website_asset_id' => $this->second->id, 'brand_id' => $this->brand->id, 'cluster_id' => $cluster->id, 'type' => 'question',
            'question' => 'Çankaya implant', 'title' => 'İmplant nerede yapılır', 'status' => 'planned']);
        $idea = $this->idea($this->second, 'İmplant nerede yapılır', ['query' => 'çankaya implant', 'topic_id' => $topic->id]);

        $this->assertSame('not_offered', app(ContentPlanner::class)->writeArticle($idea)['status']);

        $this->assertSame(Suggestion::DISMISSED, $idea->fresh()->status);
        $this->assertStringContainsString('Bu sitenin konusu değil', (string) $idea->fresh()->operator_note);
        $this->assertSame('dropped', $topic->fresh()->status);
        WriteArticleAgent::assertNeverPrompted();
    }

    public function test_a_text_written_before_the_rule_stops_at_the_last_check_and_at_the_send_lock(): void
    {
        ContentReviewAgent::fake()->preventStrayPrompts();
        $old = ['title' => 'İmplant sonrası beslenme', 'html' => '<h2>Beslenme</h2><p>İlk gün ılık çorba içilir; sorularınız için şubemizdeyiz.</p>', 'language' => 'tr', 'reference' => 'x'];
        $written = fn (DigitalAsset $site): Suggestion => $this->idea($site, 'İmplant sonrası beslenme', ['article' => $old, 'check_fixes' => ContentAutopilot::CHECK_FIXES, 'autopilot' => ['date' => now()->toDateString()]], Suggestion::APPROVED);

        $idea = $written($this->second);
        app(ContentAutopilot::class)->review($this->second);
        $review = (array) data_get($idea->fresh()->action, 'autopilot.review');
        $this->assertSame('wrong', $review['verdict']);
        $this->assertStringContainsString('şubemiz', $review['reason']);
        ContentReviewAgent::assertNeverPrompted();

        $gate = app(ContentComplianceGate::class);
        $gate->assertCompliant($this->brand, ArticleDraft::fromArray($old), 'Yazı', $this->site);
        $fix = fn (DigitalAsset $site): ExternalWriteAction => ExternalWriteAction::query()->create(['channel' => ExternalWriteAction::CHANNEL_WORDPRESS, 'action' => ExternalWriteAction::ACTION_SITE_FIX,
            'digital_asset_id' => $site->id, 'brand_id' => $this->brand->id, 'status' => 'queued', 'requested_by' => $this->admin->id,
            'request_payload' => ['changes' => [['type' => 'meta_title', 'object_id' => 5, 'reference' => '/implant/', 'value' => 'İmplant | Panorama Ankara']]]]);
        $this->assertStringContainsString('Panorama', (string) RedLines::crossed($fix($this->second)));
        $this->assertNull(RedLines::crossed($fix($this->site)));

        $this->expectException(ValidationException::class);
        $gate->assertCompliant($this->brand, ArticleDraft::fromArray($old), 'Yazı', $this->second);
    }

    public function test_the_lines_are_kept_per_site_from_the_brand_settings_and_over_mcp(): void
    {
        Livewire::test(BrandSettings::class, ['brandId' => $this->brand->id])->assertSee('Siteye özel anlatım')
            ->assertSet('siteNever.'.$this->second->id, "Panorama\nÇankaya\nşubemiz\n30 yıl")
            ->set('siteNever.'.$this->second->id, "Panorama\n\n Panorama ")->call('saveSiteIdentity', $this->second->id)
            ->assertSet('siteNever.'.$this->second->id, 'Panorama')->assertSee('kaydedildi');
        $this->assertSame(['Panorama'], SiteIdentity::for($this->second)->never);

        MoxdopServer::tool(SaveBrandFact::class, ['brand_id' => $this->brand->id, 'site_id' => $this->second->id, 'field' => 'dont_say', 'value' => "Çankaya\nşube"])->assertOk()->assertSee('Çankaya');
        MoxdopServer::tool(SaveBrandFact::class, ['brand_id' => $this->brand->id, 'site_id' => $this->second->id, 'field' => 'phone', 'value' => '0312'])->assertHasErrors();
        MoxdopServer::tool(SaveBrandFact::class, ['brand_id' => $this->brand->id, 'site_id' => 999999, 'field' => 'say', 'value' => 'x'])->assertHasErrors();
        $this->assertSame(['Panorama', 'Çankaya', 'şube'], SiteIdentity::for($this->second)->never);
        $this->assertSame([$this->second->id], array_column(app(BrandBriefing::class)->brand($this->brand)['site_rules'], 'site_id'));
        $this->assertSame([], ForbiddenTerms::forBrand($this->brand, $this->site)->own('Panorama Ankara Çankaya şubesi'));

        // Both boxes empty: the site speaks for the brand again.
        SiteIdentity::write($this->second, [], []);
        $this->assertSame(0, BrandMemory::query()->where('kind', SiteIdentity::KIND)->count());
    }
}
