<?php

namespace Tests\Feature\Site;

use App\Ai\Agents\Site\ContentReviewAgent;
use App\Jobs\Site\RunSiteOperationJob;
use App\Livewire\Operator\Work\ContentResultsCard;
use App\Mcp\Servers\MoxdopServer;
use App\Mcp\Tools\ContentResults;
use App\Mcp\Tools\GetTasks;
use App\Mcp\Tools\SubmitResults;
use App\Models\AiTask;
use App\Models\MoxiMessage;
use App\Models\Suggestion;
use App\Services\AiTasks\AiTaskQueue;
use App\Services\AiTasks\TaskRef;
use App\Services\Calendar\QuickCapture;
use App\Services\Site\ContentFormat;
use App\Services\Site\ContentPosts;
use App\Services\Site\SiteOperations;
use App\Services\Site\SiteSuggestionTypes;
use App\Services\Site\TopicFit;
use App\Services\Site\WriterBooks;
use App\Services\Work\ContentAutopilot;
use App\Services\Work\ContentWeekPlan;
use App\Support\Ai\AiRouteKeys;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * İçerik motoru korumaları (yakup, 2026-11-28): an answer never lands on another idea (task_ref, subject check, small
 * packs), the check reads the corrected text (never the verdict of the earlier one), knows the brand's services and
 * holds an article only for a blocking problem; articles held under the old rules are checked once more.
 */
final class ContentEngineGuardsTest extends SiteTestCase
{
    private const array ARTICLE_SCHEMA = ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'html' => ['type' => 'string']], 'required' => ['title', 'html']];

    protected function setUp(): void
    {
        parent::setUp();
        config(['moxdop-mcp.token' => 'test-mcp-token']);
        $this->enableAi();
        $this->travelTo(CarbonImmutable::parse('2026-11-30 05:00', 'Europe/Istanbul'));
    }

    private function articleTask(int $n, string $title): AiTask
    {
        return AiTask::query()->create(['operation' => AiRouteKeys::SITE_WRITE_ARTICLE, 'resume_key' => hash('sha256', 'run-'.$n), 'sequence' => 1, 'input_hash' => 'h'.$n,
            'status' => AiTask::PENDING, 'instructions' => 'Yaz', 'input' => "DATA_JSON\n".json_encode(['plan' => ['title' => $title], 'language' => 'tr'], JSON_UNESCAPED_UNICODE),
            'output_schema' => self::ARTICLE_SCHEMA, 'resume' => serialize(new RunSiteOperationJob($this->site->id, SiteOperations::WRITE_ARTICLE, ['suggestion_id' => $n]))]);
    }

    /** @param  array<string, mixed>  $action */
    private function idea(string $title, array $action): Suggestion
    {
        return Suggestion::query()->create([
            'brand_id' => $this->brand->id, 'channel' => 'search', 'decision_key' => 'site.content', 'fingerprint' => hash('sha256', $title), 'material_hash' => 'm',
            'title' => $title, 'reason' => 'Sorgu 120 gösterim aldı.', 'priority' => 3, 'action_type' => SiteSuggestionTypes::CONTENT, 'status' => Suggestion::APPROVED,
            'action' => array_merge(['site_id' => $this->site->id, 'kind' => 'new', 'page_type' => 'blog', 'outline' => ['Giriş'], 'questions' => []], $action),
            'evidence' => [], 'target_type' => 'site', 'target_id' => $this->site->id, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    public function test_articles_come_one_per_call_and_an_answer_under_another_tasks_id_is_refused(): void
    {
        Queue::fake();
        $hair = $this->articleTask(1, 'Saç ekimi ameliyatı ne kadar sürer?');
        $beard = $this->articleTask(2, 'Sakal ekimi sonrası kızarıklık ne zaman geçer?');

        $served = MoxdopServer::tool(GetTasks::class, ['operation' => AiRouteKeys::SITE_WRITE_ARTICLE, 'limit' => 25]);
        $served->assertOk()->assertSee('"task_ref":"'.$hair->id.' · Saç ekimi')->assertDontSee('Sakal ekimi')->assertSee('"task_ref":{"type":"string"');
        $this->assertSame(AiTask::PENDING, $beard->fresh()->status, 'one article per call');

        $text = ['title' => 'Saç ekimi ameliyatı ne kadar sürer?', 'html' => '<p>Saç ekimi ameliyatı greft sayısına göre birkaç saat sürer.</p>'];
        // No task_ref, then the other task's: refused both times, nothing stored.
        MoxdopServer::tool(SubmitResults::class, ['results' => [['id' => $hair->id, 'output' => $text]]])->assertOk()->assertSee('task_ref')->assertSee('"stored":[]');
        MoxdopServer::tool(SubmitResults::class, ['results' => [['id' => $beard->id, 'output' => $text + ['task_ref' => TaskRef::for($hair)]]]])
            ->assertOk()->assertSee('"stored":[]');
        $this->assertTrue($beard->fresh()->isOpen());

        // Its own task_ref but a text about another subject: refused by the subject check.
        $other = ['title' => 'Plise perde fiyatları', 'html' => '<p>Plise perde ölçüye göre hazırlanır, kumaş ve mekanizma seçimi belirleyicidir.</p>'];
        MoxdopServer::tool(SubmitResults::class, ['results' => [['id' => $hair->id, 'output' => $other + ['task_ref' => TaskRef::for($hair)]]]])
            ->assertOk()->assertSee('"stored":[]');

        MoxdopServer::tool(SubmitResults::class, ['results' => [['id' => $hair->id, 'output' => $text + ['task_ref' => TaskRef::for($hair)]]]])
            ->assertOk()->assertSee('"stored":['.$hair->id.']');
        $this->assertSame($text, $hair->fresh()->output, 'stored without the task_ref');
    }

    public function test_a_brief_that_says_it_searched_must_list_the_results_it_read(): void
    {
        $task = AiTask::query()->create(['operation' => AiRouteKeys::CONTENT_BRIEF, 'resume_key' => hash('sha256', 'brief'), 'sequence' => 1, 'input_hash' => 'b', 'status' => AiTask::PENDING,
            'instructions' => 'Özet', 'input' => "DATA_JSON\n".json_encode(['title' => 'İmplant sonrası beslenme', 'focus_query' => 'implant sonrası ne yenir'], JSON_UNESCAPED_UNICODE),
            'output_schema' => ['type' => 'object'], 'resume' => serialize(new RunSiteOperationJob($this->site->id, SiteOperations::WRITE_ARTICLE, ['suggestion_id' => 9]))]);
        $brief = ['searched' => true, 'intent' => 'İmplant sonrası beslenme', 'outline' => ['İmplant sonrası ilk gün ne yenir?'], 'must_cover' => ['Yumuşak gıdalar'], 'top_results' => []];
        Queue::fake();

        $this->assertNotSame([], app(AiTaskQueue::class)->submit($task, $brief), 'searched without results');
        $this->assertSame([], app(AiTaskQueue::class)->submit($task->fresh(), ['top_results' => [
            ['title' => 'a', 'url' => 'https://a.example/x', 'covers' => []], ['title' => 'b', 'url' => 'https://b.example/x', 'covers' => []], ['title' => 'c', 'url' => 'https://c.example/x', 'covers' => []],
        ]] + $brief));
    }

    public function test_topic_fit_tells_another_subject_and_leaves_other_languages_alone(): void
    {
        $this->assertTrue(TopicFit::fits('Duvar kağıdı odaya ne katar?', 'Duvar kağıdı odanın havasını değiştirir.'));
        $this->assertFalse(TopicFit::fits('Duvar kağıdı odaya ne katar?', 'Plise perde fiyatları ölçüye ve kumaşa göre değişir, montaj için keşif yapılır.'));
        $this->assertTrue(TopicFit::fits('Saç ekimi ameliyatı ne kadar sürer?', 'A hair transplant takes several hours depending on the graft count.'), 'another language cannot be told');
        $this->assertTrue(TopicFit::fits('İmplant', 'Başka bir konu.'), 'one subject word cannot be told');
    }

    public function test_a_title_reads_as_turkish_only_by_turkish_letters_or_words(): void
    {
        $this->assertTrue(TopicFit::turkish('Çene sarkması dolgu ile düzelir mi?'));
        $this->assertTrue(TopicFit::turkish('Botoks ne zaman etki eder'));
        $this->assertFalse(TopicFit::turkish('Rhinoplasty recovery week by week'));
        $this->assertFalse(TopicFit::turkish('Zähne bleichen für Raucher'));
        $this->assertSame('unknown', TopicFit::verdict('Bonding', 'Saç ekimi'));
    }

    public function test_the_check_reads_the_corrected_text_and_knows_the_brands_services(): void
    {
        Queue::fake();
        $article = fn (string $html): array => ['title' => 'İmplant sonrası beslenme', 'html' => $html, 'language' => 'tr'];
        $idea = $this->idea('İmplant sonrası beslenme', ['article' => $article('<p>İmplant sonrası beslenme için ilk gün yumuşak gıdalar önerilir, garanti sonuç alınır.</p>'), 'autopilot' => ['date' => '2026-11-30']]);
        $packs = [];
        ContentReviewAgent::fake(function (string $prompt) use (&$packs): array {
            $packs[] = $pack = json_decode(substr($prompt, strlen("DATA_JSON\n")), true);
            $bad = str_contains((string) data_get($pack, 'items.0.html'), 'garanti sonuç');

            return ['items' => [['id' => 0, 'verdict' => $bad ? 'wrong' : 'ok', 'reason' => $bad ? 'Sonuç vaadi: «garanti sonuç».' : 'Uygun.']]];
        });

        app(ContentAutopilot::class)->review($this->site);
        $this->assertArrayHasKey('services', $packs[0]['brand']);
        $this->assertArrayHasKey('areas', $packs[0]['brand']);
        $this->assertContains('internal_links', $packs[0]['checked_by_system']);
        $this->assertSame(1, $idea->fresh()->action['check_fixes'], 'held and sent to be corrected');

        // The writer corrected it: the check reads the new text.
        $action = $idea->fresh()->action;
        unset($action['revise_from']);
        $action['article'] = $article('<p>İmplant sonrası beslenme için ilk gün yumuşak gıdalar önerilir.</p>');
        $idea->forceFill(['action' => $action])->save();
        app(ContentAutopilot::class)->review($this->site);

        $review = $idea->fresh()->action['autopilot']['review'];
        $this->assertSame(['ok', ContentAutopilot::REVIEW_RULES], [$review['verdict'], $review['rules']]);
        $this->assertCount(2, $packs);
    }

    public function test_an_article_held_under_the_old_rules_is_checked_once_more(): void
    {
        Queue::fake();
        $article = ['title' => 'İmplant sonrası beslenme', 'html' => '<p>İmplant sonrası beslenme için ilk gün yumuşak gıdalar önerilir.</p>', 'language' => 'tr'];
        $idea = $this->idea('İmplant sonrası beslenme', ['article' => $article, 'check_fixes' => 3,
            'autopilot' => ['date' => '2026-11-30', 'review' => ['verdict' => 'unsure', 'reason' => 'Yazı: iç link doğrulanamadı.', 'at' => now()->subDay()->toIso8601String()]]]);
        ContentReviewAgent::fake(fn (): array => ['items' => [['id' => 0, 'verdict' => 'ok', 'reason' => 'Uygun.']]]);

        app(ContentAutopilot::class)->review($this->site);

        $action = $idea->fresh()->action;
        $this->assertSame('ok', $action['autopilot']['review']['verdict']);
        $this->assertArrayNotHasKey('check_fixes', $action);
        $this->assertSame([$idea->id], app(ContentAutopilot::class)->ready()->pluck('id')->all());
    }

    public function test_a_text_about_another_subject_or_in_another_language_is_written_again_from_its_plan(): void
    {
        Queue::fake();
        $crossed = $this->idea('Duvar kağıdı odaya ne katar?', ['autopilot' => ['date' => '2026-11-30'],
            'article' => ['title' => 'Plise perde fiyatları', 'html' => '<p>Plise perde fiyatları ölçüye ve kumaşa göre değişir, montaj için keşif yapılır.</p>', 'language' => 'tr']]);
        ContentReviewAgent::fake(fn (): array => ['items' => [['id' => 0, 'verdict' => 'ok', 'reason' => 'Uygun.']]]);

        app(ContentAutopilot::class)->review($this->site);

        $action = $crossed->fresh()->action;
        $this->assertArrayNotHasKey('article', $action);
        $this->assertArrayNotHasKey('revise_from', $action, 'nothing of the foreign text is kept');
        Queue::assertPushed(RunSiteOperationJob::class, fn (RunSiteOperationJob $job): bool => $job->params === ['suggestion_id' => $crossed->id]);
    }

    public function test_format_rules_fix_the_questions_heading_and_tell_turkish(): void
    {
        $this->assertSame('<h2>Frequently asked questions</h2><h3>How long?</h3>', ContentFormat::localizeFaqHeading('<h2>Sık sorulan sorular</h2><h3>How long?</h3>', 'en'));
        $this->assertSame('<h2>Sık sorulan sorular</h2>', ContentFormat::localizeFaqHeading('<h2>Sık sorulan sorular</h2>', 'tr'));
        $this->assertTrue(ContentFormat::readsTurkish('Saç ekimi ameliyatı kişiye göre değişir, işlem tek günde yapılır.'));
        $this->assertFalse(ContentFormat::readsTurkish('A hair transplant is done in one day at Buşra Nur Özger in İstanbul and takes several hours of careful work.'));
    }

    public function test_what_goes_to_the_site_ends_with_its_date_and_an_update_must_really_change_the_page(): void
    {
        $day = CarbonImmutable::parse('2026-11-30', 'Europe/Istanbul');
        $html = ContentFormat::stamp('<p>Metin.</p>', 'tr', $day, 'Dt. Ayşe Kaya, bilgi@panorama.com.tr');
        $this->assertStringContainsString('<p class="last-updated"><small>Son güncelleme: 30 Kasım 2026 · Editör: Dt. Ayşe Kaya, bilgi@panorama.com.tr</small></p>', $html);
        $again = ContentFormat::stamp($html, 'en', $day->addDay());
        $this->assertSame(1, substr_count($again, 'last-updated'), 'the line is replaced, never repeated');
        $this->assertStringContainsString('Last updated: 1 December 2026', $again);
        $this->assertStringNotContainsString('Editor', $again);

        $old = implode(' ', array_map(fn (int $n): string => 'Bu sayfanın cümlesi '.$n.' numaralı tedavi adımını anlatır.', range(1, 20)));
        $same = '<p>'.$old.'</p><p>Yeni eklenen tek cümle burada durur işte.</p>';
        $this->assertLessThan(ContentAutopilot::REAL_CHANGE, ContentFormat::changedShare($same, $old));
        $fresh = '<p>'.$old.'</p>'.implode('', array_map(fn (int $n): string => '<p>Hastaların sorduğu soru '.$n.' için açık bir cevap verilir.</p>', range(1, 6)));
        $this->assertGreaterThan(ContentAutopilot::REAL_CHANGE, ContentFormat::changedShare($fresh, $old));
        $this->assertNull(ContentFormat::changedShare('<p>Kısa.</p>', $old));
    }

    public function test_a_written_article_without_a_day_is_dated_forward_and_the_writer_gets_the_books(): void
    {
        $first = $this->idea('Zirkonyum kaplama kaç yıl dayanır?', ['article' => ['title' => 'Zirkonyum kaplama kaç yıl dayanır?', 'html' => '<p>x</p>']]);
        $second = $this->idea('İmplant sonrası ne yenir?', ['article' => ['title' => 'İmplant sonrası ne yenir?', 'html' => '<p>x</p>']]);
        $held = $this->idea('Tutulan yazı', ['article' => ['title' => 'Tutulan yazı', 'html' => '<p>x</p>'], 'autopilot' => ['review' => ['verdict' => 'wrong']]]);

        $this->assertSame(2, app(ContentAutopilot::class)->scheduleBacklog($this->site));

        $this->assertSame(['2026-12-08', '2026-12-10'], [$first->fresh()->action['autopilot']['date'], $second->fresh()->action['autopilot']['date']], 'after this week, every two days');
        $this->assertTrue($first->fresh()->action['autopilot']['backlog']);
        $this->assertNull(data_get($held->fresh()->action, 'autopilot.date'));
        $this->assertSame(0, app(ContentAutopilot::class)->scheduleBacklog($this->site));

        $books = WriterBooks::for($this->brand);
        $this->assertCount(3, $books);
        $this->assertStringContainsString('SEO usta kitabı', $books[0]);
    }

    public function test_a_scheduled_article_past_its_hour_gets_the_sites_scheduler_called(): void
    {
        Http::fake(['*/wp-cron.php*' => Http::response('', 200)]);
        $this->idea('Gönderilmiş yazı', ['article_write_id' => 7]);
        Cache::put(ContentPosts::cacheKey((int) $this->site->id), [11 => ['status' => 'future', 'date_gmt' => now()->subHour()->toDateTimeString()],
            12 => ['status' => 'future', 'date_gmt' => now()->addDay()->toDateTimeString()], 13 => ['status' => 'publish', 'date_gmt' => now()->subDay()->toDateTimeString()]], 3600);

        $this->artisan('moxdop:content:wake-schedules')->assertSuccessful();

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'panorama.com.tr/wp-cron.php'));
        $this->assertSame(1, Cache::get(ContentPosts::wakeKey((int) $this->site->id))['due']);

        Http::fake();
        Cache::put(ContentPosts::cacheKey((int) $this->site->id), [12 => ['status' => 'future', 'date_gmt' => now()->addDay()->toDateTimeString()]], 3600);
        $this->assertSame(['sites' => 0, 'due' => 0, 'left' => 0, 'rescheduled' => 0], app(ContentPosts::class)->wakeDue());
        Http::assertNothingSent();
    }

    public function test_mondays_plan_is_one_line_in_yapilacaklar_and_its_yes_approves_the_week(): void
    {
        Queue::fake();
        $week = ContentAutopilot::today()->startOfWeek()->toDateString();
        $idea = $this->idea('Zirkonyum kaplama kaç yıl dayanır?', ['plan' => ['week' => $week, 'date' => $week, 'proposed_at' => now()->toIso8601String()]]);
        $idea->forceFill(['status' => Suggestion::OPEN])->save();
        $plan = app(ContentWeekPlan::class);

        $ask = $plan->announce($this->admin);

        $this->assertNotNull($ask);
        $this->assertStringStartsWith('Bu haftanın içerik planını onaylıyor musun? 1 markada 1 satır', $ask->title);
        $this->assertStringContainsString('1 yeni yazı', (string) $ask->notes);
        $this->assertSame($ask->id, $plan->announce($this->admin)->id, 'asked once a week');
        $this->assertFalse(ContentWeekPlan::weekApproved());

        app(QuickCapture::class)->decide((int) $this->admin->id, (int) $ask->id, true);

        $this->assertTrue(ContentWeekPlan::weekApproved());
        $this->assertNotNull(data_get($idea->fresh()->action, 'plan.approved_at'));
        $this->assertSame(Suggestion::APPROVED, $idea->fresh()->status);
        $this->assertSame(0, MoxiMessage::query()->count(), 'the yes is done here, nothing waits for a queue round');
        Livewire::test(ContentResultsCard::class)->assertOk();
    }

    public function test_content_results_reads_the_engine_state(): void
    {
        $this->idea('İmplant sonrası beslenme', ['article' => ['title' => 'İmplant sonrası beslenme', 'html' => '<p>x</p>', 'language' => 'tr'], 'check_fixes' => ContentAutopilot::CHECK_FIXES,
            'autopilot' => ['date' => '2026-11-30', 'review' => ['verdict' => 'wrong', 'reason' => 'Sonuç vaadi.', 'at' => now()->toIso8601String(), 'rules' => ContentAutopilot::REVIEW_RULES]]]);

        MoxdopServer::tool(ContentResults::class, ['site_id' => $this->site->id, 'detail' => true])->assertOk()
            ->assertSee('"held":1')->assertSee('Sonuç vaadi.')->assertSee('"published":0');
    }
}
