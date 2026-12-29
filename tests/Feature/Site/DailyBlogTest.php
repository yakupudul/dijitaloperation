<?php

namespace Tests\Feature\Site;

use App\Ai\Agents\Site\WeeklyContentAgent;
use App\Jobs\Site\RunSiteOperationJob;
use App\Models\CoreConnection;
use App\Models\CoreConnectionCredential;
use App\Models\ExternalWriteAction;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\Suggestion;
use App\Services\Site\BrandCover;
use App\Services\Site\ContentMap;
use App\Services\Site\ContentPlanner;
use App\Services\Site\DailyBlog;
use App\Services\Site\SiteOperations;
use App\Services\Social\SocialPlanner;
use App\Services\Work\ContentAutopilot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/**
 * Günlük blog (yakup 2026-11-12): moximu.com publishes two articles a day without approval, through a quality gate, with
 * its own drawn cover; one line only, the weekly cycle leaves the site.
 */
final class DailyBlogTest extends SiteTestCase
{
    private const string SECRET = 'sssssssssssssssssssssssssssssssssssssssssss';

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand->forceFill(['auto_blog' => ['per_day' => 2, 'times' => ['09:00', '15:00']]])->save();
    }

    private function connection(): void
    {
        $connection = CoreConnection::factory()->create(['digital_asset_id' => $this->site->id, 'type' => 'wordpress_connector', 'enabled' => true,
            'config' => ['pairing_state' => 'paired', 'snapshot_url' => 'https://panorama.com.tr/wp-json/moxdop/v1/snapshot', 'plugin_version' => '1.37.0']]);
        CoreConnectionCredential::factory()->create(['connection_id' => $connection->id, 'encrypted_payload' => ['client_id' => 'client-1', 'shared_secret' => self::SECRET]]);
    }

    private function body(int $words = 520): string
    {
        $sentence = 'Panorama Ankara hastaların aradığı tedaviyi açık ve sade bir dille anlatır ve her sayfayı ölçer.';
        $paragraphs = '';
        for ($i = 0; $i * 15 < $words; $i++) {
            $paragraphs .= '<p>'.$sentence.'</p>';
        }

        return '<h2>Doğru kategori</h2>'.$paragraphs.'<h2>Haftalık gönderi</h2><p>Her hafta bir bilgi gönderisi girilir.</p>';
    }

    /** @param  array<string, mixed>  $action */
    private function idea(string $title, string $status = Suggestion::APPROVED, array $action = [], bool $written = true): Suggestion
    {
        return Suggestion::query()->create([
            'brand_id' => $this->brand->id, 'channel' => 'search', 'decision_key' => 'site.content', 'fingerprint' => md5($title), 'material_hash' => md5($title),
            'title' => $title, 'reason' => 'Kümenin sayfası yok.', 'priority' => 3, 'evidence' => [], 'action_type' => 'content',
            'action' => array_merge(['site_id' => $this->site->id, 'kind' => 'new', 'page_type' => 'blog', 'language' => 'tr'], $written ? ['article' => [
                'title' => $title, 'slug' => 'yazi-'.md5($title), 'html' => $this->body(), 'reference' => 'moxdop-'.md5($title),
                'meta_title' => $title, 'meta_description' => 'Kısa özet.', 'excerpt' => 'Kısa özet.', 'language' => 'tr']] : [], $action),
            'status' => $status, 'target_type' => 'site', 'target_id' => $this->site->id, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    public function test_the_quality_gate_names_every_problem_and_passes_a_clean_article(): void
    {
        $clean = ['title' => 'Diş kliniği haritada nasıl öne çıkar?', 'html' => $this->body()];
        $this->assertSame([], DailyBlog::problems($clean, $this->idea('Temiz yazı'), $this->site));

        $bad = ['title' => 'Diş kliniği SEO fiyatları: ücret neye göre belirlenir ve neden değişir?',
            'html' => '<p>MoxDOP ile ilk sırayı garanti ediyoruz. Aylık 12.000 ₺ + KDV.</p>'];
        $problems = implode(' | ', DailyBlog::problems($bad, $this->idea('Kötü yazı'), $this->site));
        foreach (['başlık', 'iki nokta', 'MoxDOP', 'garanti', 'fiyat', 'kelime', 'Panorama Ankara adı'] as $expected) {
            $this->assertStringContainsString($expected, $problems);
        }
        $this->assertNotSame([], DailyBlog::problems(['title' => 'Kısa başlık', 'html' => $this->body().'<p>Ücret 500 TL olur.</p>'], null, null), 'TL alone is a price');
        $this->assertSame([], DailyBlog::problems(['title' => 'Kısa başlık', 'html' => $this->body().'<p>Ücret hizmet kapsamına göre değişir.</p>'], null, null));

        $this->page('/rehber/dis-klinigi-haritada-nasil-one-cikar/', 'Diş kliniği haritada nasıl öne çıkar?');
        $this->assertStringContainsString('aynı konuda yazı var', implode(' ', DailyBlog::problems($clean, $this->idea('Tekrar'), $this->site)));
    }

    public function test_another_branch_is_another_subject_and_a_forbidden_promise_is_not_a_promise(): void
    {
        $this->page('/rehber/ortodonti-hasta-yorumlarina-nasil-cevap-verir/', 'Ortodonti hasta yorumlarına nasıl cevap verir?');
        $psikolog = ['title' => 'Psikolog hasta yorumlarına nasıl cevap verir?', 'html' => $this->body()];
        $this->assertSame([], DailyBlog::problems($psikolog, $this->idea('Psikolog yorum'), $this->site));
        $this->assertTrue(ContentMap::otherBranch('Psikolog reklam kuralları', 'Psikiyatrist reklam kuralları'));
        $this->assertFalse(ContentMap::otherBranch('Diş kliniği reklam kuralları', 'Diş kliniği reklam yasağı'));

        $this->assertNull(DailyBlog::promise('<p>Tanıtımda sonuç sözü verilmez ve garanti ifadesi kullanılmaz.</p>'));
        $this->assertNull(DailyBlog::promise('<p>Yönetmelik yüzde yüz başarı gibi ifadeleri yasaklar; garanti veren ajanslardan uzak durun.</p>'));
        $this->assertSame('garanti', DailyBlog::promise('<p>Bu yöntemle ilk sayfayı garanti ediyoruz.</p>'));
        $this->assertNotNull(DailyBlog::promise('<p>Size kesin sonuç sunuyoruz.</p>'));
    }

    public function test_one_line_takes_the_waiting_titles_and_the_weekly_cycle_leaves_the_site(): void
    {
        Queue::fake();
        $waiting = $this->idea('Google Ads hesabında ilk optimizasyon', Suggestion::APPROVED, [], false);
        foreach (['Hasta formu neden gelmez', 'Klinik web sitesi ne zaman yenilenir', 'Google yorumlarına cevap verme düzeni', 'Sağlık turizmi için dil sayfaları',
            'Klinik reklamında yasak ifadeler', 'Instagram reklamında hedef kitle seçimi', 'Search Console raporu okuma', 'Hekim profili sayfası nasıl yazılır'] as $title) {
            $this->idea($title, Suggestion::OPEN, [], false);
        }
        $this->idea('İzmir diş kliniği haritada nasıl öne çıkar', Suggestion::OPEN, [], false);

        $started = app(DailyBlog::class)->produce($this->site, $this->admin);

        $this->assertSame(DailyBlog::BUFFER, $started);
        $this->assertTrue(DailyBlog::taken($waiting->fresh()), 'the approved waiting title joins the line first');
        $this->assertSame(DailyBlog::BUFFER, Suggestion::query()->where('status', Suggestion::APPROVED)->get()->filter(fn (Suggestion $s): bool => DailyBlog::taken($s))->count());
        $this->assertSame('yerel', DailyBlog::lane(Suggestion::query()->where('title', 'like', 'İzmir%')->sole()));
        $this->assertSame('daily_blog', app(ContentAutopilot::class)->planWeek($this->site, $this->admin)['reason']);
        $this->assertSame(0, app(ContentAutopilot::class)->plan($this->site, $this->admin)['planned']);
        $this->assertSame(0, app(DailyBlog::class)->produce($this->site, $this->admin), 'the line is full');
    }

    public function test_an_empty_pool_asks_the_idea_run_with_the_topic_map_and_not_again_for_hours(): void
    {
        Queue::fake();

        $this->assertSame(0, app(DailyBlog::class)->produce($this->site, $this->admin));

        Queue::assertPushed(RunSiteOperationJob::class, fn ($job): bool => $job->operation === SiteOperations::WEEKLY_CONTENT
            && ($job->params['cycle']['new'] ?? 0) >= DailyBlog::BUFFER && ($job->params['cycle']['update'] ?? null) === 0);
        app(DailyBlog::class)->produce($this->site, $this->admin);
        Queue::assertPushed(RunSiteOperationJob::class, 1);
    }

    public function test_checked_articles_go_scheduled_to_the_morning_and_afternoon_slots_with_the_sales_paragraph(): void
    {
        Queue::fake();
        $this->connection();
        $this->page('/hizmetlerimiz/google-isletme-profili/', 'Google İşletme Profili · Moximu');
        $this->page('/ucretsiz-klinik-analizi/', 'Ücretsiz ön değerlendirme');
        $ok = ['autopilot' => ['review' => ['verdict' => 'ok', 'reason' => '', 'at' => now()->toIso8601String()]]];
        $guide = $this->idea('Google İşletme Profili nasıl kurulur?', Suggestion::APPROVED, $ok + ['daily' => ['lane' => 'rehber']]);
        $local = $this->idea('Ankara diş kliniği haritada nasıl görünür?', Suggestion::APPROVED, $ok + ['daily' => ['lane' => 'yerel']]);
        $held = $this->idea('Kontrolde kalan yazı', Suggestion::APPROVED, ['daily' => ['lane' => 'rehber'], 'autopilot' => ['review' => ['verdict' => 'wrong', 'reason' => 'x', 'at' => now()->toIso8601String()]], 'check_fixes' => 3]);
        $this->assertSame(0, app(ContentAutopilot::class)->ready()->count(), 'the daily click never takes this line');
        $outside = $this->idea('Hattın dışında kalan yazı', Suggestion::APPROVED, $ok);
        $this->assertSame(0, app(ContentAutopilot::class)->ready()->count(), 'nor an article of this brand outside the line (it would go as an undated draft)');
        $outside->delete();

        $now = CarbonImmutable::parse('2026-11-13 07:30', 'Europe/Istanbul');
        $this->travelTo($now); // the slot has to be in the future for the post to go scheduled
        $sent = app(DailyBlog::class)->publish($this->site, $this->admin, $now);

        $this->assertSame(2, $sent, json_encode([$guide->fresh()->action['daily'] ?? null, $local->fresh()->action['daily'] ?? null], JSON_UNESCAPED_UNICODE));
        $this->assertSame('2026-11-13 09:00', data_get($guide->fresh()->action, 'daily.slot'), 'the guide takes the morning');
        $this->assertSame('2026-11-13 15:00', data_get($local->fresh()->action, 'daily.slot'), 'the city article the afternoon');
        $this->assertNull(data_get($held->fresh()->action, 'daily.slot'), 'a held article never goes');
        $write = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_ARTICLE_DRAFTS)->orderBy('id')->first();
        $draft = $write->request_payload['drafts'][0]['draft'];
        $this->assertTrue($draft['schedule']);
        $this->assertSame('Google İşletme Profili', DailyBlog::shelf('Google İşletme Profili nasıl kurulur?'));
        $this->assertSame('Google Ads', DailyBlog::shelf('Google reklam kâr ve zarar hesaplama nasıl yapılır?'));
        $this->assertSame('SEO', DailyBlog::shelf('Klinik SEO nasıl ölçülür?'));
        $this->assertSame('2026-11-13T06:00:00+00:00', $draft['post_date']);
        $html = (string) data_get($guide->fresh()->action, 'article.html');
        $this->assertStringContainsString('https://panorama.com.tr/hizmetlerimiz/google-isletme-profili/', $html);
        $this->assertStringContainsString('ücretsiz ön değerlendirme', $html);
        $this->assertSame('2026-11-14 09:00', app(DailyBlog::class)->freeSlots($this->site, $now)[0]->format('Y-m-d H:i'), 'the next free slot is tomorrow morning');
        $this->brand->forceFill(['cover_style' => BrandCover::MOXIMU_REHBER])->save();
        app(DailyBlog::class)->instagramDraft($guide->fresh(), $now->setTime(9, 0));
        $social = SocialPost::query()->find((int) data_get($guide->fresh()->action, 'daily.instagram_id'));
        $this->assertNotNull($social, 'the article gets its social post');
        SocialAccount::query()->create(['platform' => 'instagram', 'external_id' => 'IG1', 'username' => 'moximucom', 'access_token' => 't', 'page_id' => 'P1', 'enabled' => true]);
        app(SocialPlanner::class)->syncTargets($social, DailyBlog::SOCIAL_PLATFORMS);
        $this->assertSame(0, $social->targets()->whereHas('account', fn ($q) => $q->where('platform', 'instagram'))->count(), 'blog posts never go to Instagram');
        $this->assertStringContainsString('https://panorama.com.tr/rehber/yazi-', (string) $social->linkedin_text, 'LinkedIn gets the article link for its card');
        app(DailyBlog::class)->instagramDraft($local->fresh(), $now->setTime(15, 0));
        $city = SocialPost::query()->find((int) data_get($local->fresh()->action, 'daily.instagram_id'));
        $this->assertNotNull($city, 'the city article still gets its Instagram post');
        $this->assertNull($city->linkedin_text, 'a city article never goes to LinkedIn');
        $second = $this->idea('Klinik SEO nasıl ölçülür?', Suggestion::APPROVED, $ok + ['daily' => ['lane' => 'rehber']]);
        $this->assertFalse(DailyBlog::linkedinWanted($second, $now->addDays(3)->setTime(9, 0)), 'one blog post a week on LinkedIn');
        $this->assertTrue(DailyBlog::linkedinWanted($second, $now->addDays(8)->setTime(9, 0)), 'next week a guide goes again');
    }

    public function test_the_sales_paragraph_never_links_a_service_on_a_shared_word_only(): void
    {
        $this->page('/hizmetlerimiz/google-isletme-profili/', 'Google İşletme Profili · Moximu');
        $this->page('/hizmetlerimiz/google-ads/', 'Google Ads yönetimi · Moximu');
        $this->page('/ucretsiz-klinik-analizi/', 'Ücretsiz ön değerlendirme');
        $linked = $this->idea('Google Ads danışmanına nasıl ulaşılır?');
        $action = $linked->action;
        $action['article']['html'] .= '<p><a href="https://panorama.com.tr/hizmetlerimiz/google-ads/">Google Ads</a></p>';
        $linked->forceFill(['action' => $action])->save();
        app(DailyBlog::class)->decorate($linked, $this->site);
        $html = (string) data_get($linked->fresh()->action, 'article.html');
        $this->assertStringNotContainsString('google-isletme-profili', $html, 'only "google" is shared: no Business Profile link');
        $this->assertStringContainsString('ücretsiz ön değerlendirme', $html);

        $plain = $this->idea('Google Ads hesabında ilk optimizasyon');
        app(DailyBlog::class)->decorate($plain, $this->site);
        $this->assertStringContainsString('/hizmetlerimiz/google-ads/', (string) data_get($plain->fresh()->action, 'article.html'));
    }

    public function test_without_its_own_cover_the_article_waits_instead_of_taking_a_site_photo(): void
    {
        Queue::fake();
        $this->connection();
        $this->brand->forceFill(['cover_style' => BrandCover::MOXIMU_REHBER])->save();
        $idea = $this->idea('Google İşletme Profili nasıl kurulur?', Suggestion::APPROVED, ['daily' => ['lane' => 'rehber'],
            'autopilot' => ['review' => ['verdict' => 'ok', 'reason' => '', 'at' => now()->toIso8601String()]]]);

        $sent = app(DailyBlog::class)->publish($this->site, $this->admin, CarbonImmutable::parse('2026-11-13 07:30', 'Europe/Istanbul'));

        $this->assertSame(0, $sent, 'the site did not take the drawn cover (no answer): nothing goes with a site photo');
        $this->assertNull(data_get($idea->fresh()->action, 'daily.slot'));
        $this->assertNull(data_get($idea->fresh()->action, 'image'));
        $this->assertSame(0, ExternalWriteAction::query()->count());
    }

    public function test_the_cover_follows_the_blog_style_with_a_motif_per_topic_and_an_instagram_portrait(): void
    {
        $cover = new BrandCover;
        foreach (array_keys(BrandCover::MOTIFS) as $motif) {
            $jpeg = $cover->render(BrandCover::MOXIMU_REHBER, ['title' => 'Google kartınız', 'title_rest' => 'ilk üçe nasıl girer?', 'tag' => 'Google İşletme Profili',
                'query' => 'yakınımdaki diş kliniği', 'items' => ['Doğru kategori', 'Hizmet listesi'], 'motif' => $motif]);
            $this->assertSame([1600, 900], array_slice(getimagesizefromstring($jpeg) ?: [], 0, 2), $motif);
        }
        $portrait = $cover->render(BrandCover::MOXIMU_REHBER, ['title' => 'Kısa başlık', 'motif' => 'harita'], true);
        $this->assertSame([1080, 1350], array_slice(getimagesizefromstring($portrait) ?: [], 0, 2));

        $this->assertSame('harita', BrandCover::motif('Diş kliniği Google İşletme Profili kurulumu'));
        $this->assertSame('olcum', BrandCover::motif('Klinik SEO nasıl ölçülür'));
        $this->assertNotSame('harita', BrandCover::motif('Google İşletme Profili yorumları ve SEO', 'harita'), 'two covers in a row differ when another family fits');
        $words = BrandCover::words($this->idea('Reklam bütçesi hedeften geriye hesaplanır'));
        $this->assertSame(['Reklam bütçesi', 'hedeften geriye hesaplanır'], [$words['title'], $words['title_rest']], 'black first part, grey rest');
        $this->assertSame(['Doğru kategori', 'Haftalık gönderi'], $words['items']);
    }

    /**
     * 2026-11-13: refresh ideas of the afternoon slot rewrote two moximu.com sales pages (/hizmetlerimiz/klinik-seo/,
     * /fiyatlar/tek-hizmet/) with blog articles. A content update may only rewrite a blog post.
     */
    public function test_a_refresh_never_rewrites_a_service_or_price_page(): void
    {
        Queue::fake();
        $this->connection();
        $service = $this->page('/hizmetlerimiz/klinik-seo/', 'Klinik SEO hizmeti', ['wp_post_id' => 64, 'wp_post_type' => 'page', 'category' => 'hizmet']);
        $post = $this->page('/rehber/klinik-seo-nasil-olculur/', 'Klinik SEO nasıl ölçülür?', ['wp_post_id' => 900, 'wp_post_type' => 'post', 'category' => 'blog']);
        $this->assertFalse(ContentPlanner::refreshable($service));
        $this->assertTrue(ContentPlanner::refreshable($post));
        $this->assertTrue(ContentPlanner::refreshable($this->page('/blog/eski-yazi/', 'Eski yazı', ['category' => 'blog'])), 'a blog page not collected from WordPress');
        $this->assertFalse(ContentPlanner::refreshable($this->page('/fiyatlar/tek-hizmet/', 'Tek hizmet fiyatları')), 'an unknown page is never rewritten');

        $ok = ['autopilot' => ['review' => ['verdict' => 'ok', 'reason' => '', 'at' => now()->toIso8601String()]]];
        $sales = $this->idea('Diş kliniği SEO hizmetinde ücret nasıl belirlenir?', Suggestion::APPROVED, $ok + ['kind' => 'update', 'page_type' => 'hizmet',
            'target_url' => (string) $service->url, 'daily' => ['lane' => 'yenileme']]);
        $sales->forceFill(['page_id' => $service->id, 'target_type' => 'page', 'target_id' => $service->id])->save();
        $this->assertFalse(ContentPlanner::updateTargetAllowed($sales->fresh()));
        $this->assertFalse(app(DailyBlog::class)->inWork($this->site)->contains('id', $sales->id), 'a sales-page refresh leaves the line');

        $now = CarbonImmutable::parse('2026-11-13 14:50', 'Europe/Istanbul');
        $this->travelTo($now);
        $this->assertSame(0, app(DailyBlog::class)->publish($this->site, $this->admin, $now), 'the afternoon slot never takes it');
        $this->assertNull(data_get($sales->fresh()->action, 'article_write_id'));
        try {
            app(ContentPlanner::class)->sendDraft($sales->fresh(), $this->admin);
            $this->fail('a sales page must never get a page update draft');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('blog yazısı değil', $e->getMessage());
        }
        $this->assertSame(0, ExternalWriteAction::query()->count(), 'nothing was written to the site');

        $refresh = $this->idea('Klinik SEO nasıl ölçülür?', Suggestion::APPROVED, $ok + ['kind' => 'update', 'target_url' => (string) $post->url, 'daily' => ['lane' => 'yenileme']]);
        $refresh->forceFill(['page_id' => $post->id, 'target_type' => 'page', 'target_id' => $post->id])->save();
        $this->assertTrue(ContentPlanner::updateTargetAllowed($refresh->fresh()));
        $this->assertTrue(app(DailyBlog::class)->inWork($this->site)->contains('id', $refresh->id), 'a blog post refresh stays in the line');

        // A new idea whose subject a sales page carries is closed, never turned into that page's update.
        $new = $this->idea('Klinik SEO hizmeti', Suggestion::OPEN, [], false);
        $outcome = app(ContentMap::class)->resolve($new);
        $this->assertSame('closed', $outcome['outcome'] ?? null);
        $this->assertSame('new', data_get($new->fresh()->action, 'kind'));
        $this->assertNull($new->fresh()->page_id);
    }

    /**
     * Marka rotası konuları (2026-11-13): Moximu's clusters all came from old Google Ads searches; the line also opens the
     * positioning's subjects (health advertising regulation), a few per run, each once.
     */
    public function test_the_line_opens_the_positioning_subjects_no_search_brings(): void
    {
        $this->enableAi();
        Queue::fake();
        $this->brand->forceFill(['cover_style' => BrandCover::MOXIMU_REHBER])->save();
        $this->assertContains('sağlık tanıtım yönetmeliği', DailyBlog::directionTopics($this->brand->fresh()));
        $prompts = [];
        WeeklyContentAgent::fake(function (string $prompt) use (&$prompts): array {
            $prompts[] = $prompt;
            $candidates = json_decode(substr($prompt, strpos($prompt, '{')), true)['candidates'] ?? [];

            return ['items' => array_map(fn (array $c): array => ['candidate_id' => $c['candidate_id'], 'language' => 'tr', 'title' => 'Rehber '.$c['candidate_id'].' '.md5((string) $c['query']),
                'kind' => 'new', 'cluster_id' => null, 'query' => null, 'page_type' => 'blog', 'target_url' => null, 'angle' => 'decision', 'outline' => ['Giriş'], 'questions' => ['Soru?'], 'reason' => 'Rota.'], $candidates)];
        });

        app(ContentPlanner::class)->weekly($this->site, null, ['tr' => 10]);

        $direction = collect(json_decode(substr($prompts[0], strpos($prompts[0], '{')), true)['candidates'])->where('source', 'direction');
        $this->assertCount(DailyBlog::DIRECTION_PER_RUN, $direction, 'a few positioning subjects a run, not the whole line');
        $first = $direction->pluck('query')->all();
        $this->assertSame(DailyBlog::DIRECTION_PER_RUN, Suggestion::query()->where('action->source', 'direction')->count());

        $prompts = [];
        app(ContentPlanner::class)->weekly($this->site, null, ['tr' => 10]);
        $again = collect(json_decode(substr($prompts[0], strpos($prompts[0], '{')), true)['candidates'])->where('source', 'direction')->pluck('query')->all();
        $this->assertSame([], array_intersect($first, $again), 'a subject that has its idea is not asked again');

        $this->brand->forceFill(['cover_style' => null])->save();
        $this->assertSame([], DailyBlog::directionTopics($this->brand->fresh()), 'other brands keep their own demand');
    }

    /** 2026-11-18: an article on its topic shelf (categories [{name}]) lost its social post: the cover words threw on the array. */
    public function test_an_article_on_its_topic_shelf_still_gets_its_social_post(): void
    {
        Queue::fake();
        $this->connection();
        $this->page('/hizmetlerimiz/google-isletme-profili/', 'Google İşletme Profili · Moximu');
        $this->page('/ucretsiz-klinik-analizi/', 'Ücretsiz ön değerlendirme');
        $this->brand->forceFill(['cover_style' => BrandCover::MOXIMU_REHBER])->save();
        SocialAccount::query()->create(['platform' => 'facebook', 'external_id' => 'FB1', 'username' => 'moximu', 'access_token' => 't', 'page_id' => 'P1', 'enabled' => true, 'brand_id' => $this->brand->id]);
        $ok = ['autopilot' => ['review' => ['verdict' => 'ok', 'reason' => '', 'at' => now()->toIso8601String()]], 'image' => ['media_id' => 55, 'url' => 'https://panorama.com.tr/k.jpg', 'motif' => 'harita']];
        $guide = $this->idea('Google İşletme Profili nasıl kurulur?', Suggestion::APPROVED, $ok + ['daily' => ['lane' => 'rehber']]);
        $now = CarbonImmutable::parse('2026-11-13 07:30', 'Europe/Istanbul');
        $this->travelTo($now);
        $sent = app(DailyBlog::class)->publish($this->site, $this->admin, $now);
        $this->assertSame(1, $sent);
        $this->assertSame([['name' => 'Google İşletme Profili']], data_get($guide->fresh()->action, 'article.categories'), 'the article went on its shelf');
        $social = SocialPost::query()->find((int) data_get($guide->fresh()->action, 'daily.instagram_id'));
        $this->assertNotNull($social, 'the article on its shelf still gets its social post');
        $this->assertSame('blog', $social->created_by);
        $this->assertSame(SocialPost::APPROVED, $social->status);
        $this->assertSame('Google İşletme Profili', BrandCover::words($guide->fresh())['tag'], 'the shelf name is the cover tag');
    }

    public function test_moximu_topics_pair_every_branch_with_every_subject_without_repeats(): void
    {
        $topics = DailyBlog::moximuTopics();
        $extra = count(DailyBlog::MOXIMU_BRANCHES) * count(DailyBlog::MOXIMU_ANGLES);

        $this->assertCount(count(DailyBlog::MOXIMU_TOPICS) + $extra, $topics);
        $this->assertSame($topics, array_values(array_unique($topics)), 'no topic twice');
        $this->assertContains('göz kliniği reklam kuralları', $topics);
        $paired = array_slice($topics, count(DailyBlog::MOXIMU_TOPICS));
        foreach (array_keys($paired) as $i) {
            if ($i === 0) {
                continue;
            }
            $this->assertNotSame(explode(' ', $paired[$i - 1])[0], explode(' ', $paired[$i])[0], 'two in a row are different branches');
            $this->assertNotSame(preg_replace('/^\\S+ \\S+ /u', '', $paired[$i - 1]), preg_replace('/^\\S+ \\S+ /u', '', $paired[$i]), 'and different subjects');
        }
    }
}
