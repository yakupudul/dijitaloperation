<?php

namespace Tests\Feature\SiteAnalytics;

use App\Livewire\Operator\Settings\SitePluginPage;
use App\Livewire\Operator\Workspace\AdClicksSection;
use App\Livewire\Operator\Workspace\BrandAnalyticsTab;
use App\Mcp\Servers\MoxdopServer;
use App\Mcp\Tools\ChannelData;
use App\Models\AdClickAddress;
use App\Models\Brand;
use App\Models\CoreAssetBinding;
use App\Models\CoreConnection;
use App\Models\CoreConnectionCredential;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\SiteMeter;
use App\Models\SiteVisit;
use App\Models\SiteVisitStep;
use App\Models\User;
use App\Panel\Models\PanelChannel;
use App\Services\Integrations\WordPress\WordPressConnectorPairingService;
use App\Services\Retention\DataRetentionService;
use App\Services\SiteAnalytics\AnalyticsPeriod;
use App\Services\SiteAnalytics\ContactMatcher;
use App\Services\SiteAnalytics\MapReport;
use App\Services\SiteAnalytics\SiteAnalyticsReport;
use App\Services\SiteAnalytics\SiteMeters;
use App\Services\SiteAnalytics\TrafficSource;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * yakup 2026-12-22 ("yap."): the connector measures who reached the business from the site (WhatsApp, phone, form), the
 * numbers stand in the panel and in the site's own MoxDOP menu, and the WhatsApp message is never touched.
 */
final class SiteAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'analytics-test-secret-0123456789abcdefghijkl';

    private const string INSTALLATION = '7c9e6679-7425-40de-944b-e07fc1f90ae7';

    private const string PHONE_BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private Brand $brand;

    private DigitalAsset $site;

    private SiteMeter $meter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 15:00:00', 'UTC'));
        $this->brand = Brand::factory()->create(['name' => 'Örnek Klinik']);
        $this->site = $this->website('example.com');
        $this->meter = app(SiteMeters::class)->for($this->site);
    }

    public function test_a_visit_from_an_ad_that_ends_on_whatsapp_is_one_contact_with_its_way(): void
    {
        $this->ping('v1aaaaaaaaaaaa', 'sayfa', ['p' => '/implant/', 'n' => 'İmplant', 's' => ['r' => '', 'q' => ['gclid' => 'CjwK-1', 'gad_campaignid' => '777'], 'p' => '/implant/', 'm' => 'İmplant']]);
        $this->travel(1)->seconds();
        $this->ping('v1aaaaaaaaaaaa', 'sayfa', ['p' => '/implant/', 'n' => 'İmplant']); // a page cache that loads the first page twice
        $this->travel(40)->seconds();
        $this->ping('v1aaaaaaaaaaaa', 'sayfa', ['p' => '/iletisim/', 'n' => 'İletişim']);
        $this->ping('v1aaaaaaaaaaaa', 'whatsapp', ['p' => '/iletisim/', 'x' => '905551112233']);
        $this->ping('v1aaaaaaaaaaaa', 'whatsapp', ['p' => '/iletisim/', 'x' => '905551112233', 'g' => 1]);
        $this->ping('v1aaaaaaaaaaaa', 'sure', ['t' => 55, 'h' => 1]);

        $visit = SiteVisit::query()->sole();
        $this->assertSame([TrafficSource::GOOGLE_ADS, '777', '/implant/', 'telefon', 2, 55], [$visit->source, $visit->campaign, $visit->entry_path, $visit->device, $visit->page_count, $visit->seconds]);
        $this->assertSame(['whatsapp', SiteVisit::TAPPED, '905551112233'], [$visit->contact_kind, $visit->contact_status, $visit->contact_target]);
        $this->assertSame(['CjwK-1', '203.0.113.9'], [$visit->click_id, $visit->ip], 'an ad click keeps its address and click id');
        $this->assertTrue($visit->is_human);

        $this->measuredSince('-25 days');
        $report = app(SiteAnalyticsReport::class)->for($this->site, 'ay');
        $this->assertSame('on', $report['state']);
        $this->assertSame([[21, 0, 0, 0, 1]], $report['people']);
        $this->assertSame([[0, 0, 1]], $report['visits']);
        $this->assertSame(['Google reklamı'], $report['sources']);
        $this->assertSame([['İmplant', '/implant/']], $report['pages']);
        $this->assertNull($report['before'], 'measurement began after the compared days');
        $this->assertSame('WhatsApp\'a geçti', $report['recent'][0]['t']);
        $this->assertSame(['Google reklamından geldi', 'İmplant sayfasını açtı', 'İletişim sayfasını açtı', 'WhatsApp\'a geçti'], array_column($report['recent'][0]['way'], 1));
        $this->assertStringNotContainsString('203.0.113.9', (string) json_encode($report), 'the site owner sees this report too');
        $this->assertStringNotContainsString('CjwK-1', (string) json_encode($report));
    }

    public function test_robots_strangers_and_ordinary_visitors_are_told_apart(): void
    {
        $this->ping('v2aaaaaaaaaaaa', 'sayfa', agent: 'Mozilla/5.0 (compatible; SemrushBot/7~bl)');
        $this->ping('v2bbbbbbbbbbbb', 'sayfa', ['a' => 1]);
        $this->ping('v2cccccccccccc', 'sayfa', origin: 'https://baska-site.com');
        $this->ping('v2dddddddddddd', 'sayfa', key: str_repeat('z', 24));
        $this->ping('kısa', 'sayfa');
        $this->assertSame(0, SiteVisit::query()->count());

        $this->ping('v2eeeeeeeeeeee', 'sayfa', ['a' => 1, 's' => ['q' => ['gclid' => 'bot-click']]]);
        $this->ping('v2ffffffffffff', 'sayfa', ['s' => ['r' => 'https://www.google.com/']], origin: 'https://www.example.com');
        $this->assertTrue(SiteVisit::query()->where('visit_key', 'v2eeeeeeeeeeee')->sole()->is_automated, 'a robot on a paid ad is kept as evidence');
        $visit = SiteVisit::query()->where('visit_key', 'v2ffffffffffff')->sole();
        $this->assertSame(['google', null, null], [$visit->source, $visit->ip, $visit->click_id], 'an ordinary visit has no address');
        $this->assertSame([], app(SiteAnalyticsReport::class)->for($this->site, 'gun')['visits'], 'nobody touched the page yet');
        $this->ping('v2ffffffffffff', 'sure', ['t' => 20, 'h' => 1], origin: 'https://www.example.com');
        $this->assertSame([[0, 0, 1]], app(SiteAnalyticsReport::class)->for($this->site, 'gun')['visits'], 'the robot is not counted');

        // A robot with a real browser: a new visitor on every page, nothing touched.
        $this->ping('v2gggggggggggg', 'sayfa', ['p' => '/kist/']);
        $this->ping('v2gggggggggggg', 'sure', ['t' => 12, 'h' => 0]);
        $this->assertSame([[0, 0, 1]], app(SiteAnalyticsReport::class)->for($this->site, 'gun')['visits'], 'a visit nobody touched is not counted');
        MoxdopServer::tool(ChannelData::class, ['brand_id' => $this->brand->id, 'dataset' => 'site.sources'])->assertOk()->assertSee('"untouched_left_out":1')->assertDontSee('dogrudan');
        $this->ping('v2gggggggggggg', 'sure', ['t' => 3, 'h' => 1]);
        $this->assertCount(2, app(SiteAnalyticsReport::class)->for($this->site, 'gun')['visits'], 'a person who typed the address is');
    }

    public function test_a_crowd_that_imitates_people_is_left_out_and_a_contact_in_it_is_kept(): void
    {
        $row = fn (int $i, string $at, string $source): array => ['digital_asset_id' => $this->site->id, 'visit_key' => $source.$at[8].$at[9].'x'.str_pad((string) $i, 10, '0', STR_PAD_LEFT), 'source' => $source, 'entry_path' => '/',
            'is_human' => true, 'started_at' => $at, 'last_at' => $at];
        SiteVisit::query()->insert(array_map(fn (int $i): array => $row($i, '2026-12-21 10:00:00', 'google'), range(1, 600)));
        SiteVisit::query()->insert(array_map(fn (int $i): array => $row($i, '2026-12-22 10:00:00', 'google'), range(1, 420)));
        SiteVisit::query()->insert(array_map(fn (int $i): array => $row($i, '2026-12-22 10:00:00', 'instagram'), range(1, 600)));
        $kept = $this->contact('kaaaaaaaaaaaaa', 'arama', '-1 day');
        $this->measuredSince('-9 days');
        $google = ['s' => ['r' => 'https://www.google.com/']];
        $visits = fn (string $period): int => array_sum(array_column(app(SiteAnalyticsReport::class)->for($this->site, $period)['visits'], 2));

        for ($i = 0; $i < 100; $i++) {
            $this->ping('fl'.str_pad((string) $i, 12, '0', STR_PAD_LEFT), 'sayfa', $google);
        }
        $this->assertSame(601, $visits('hafta'), 'the shared post and the caller of yesterday stay');
        $this->assertFalse($kept->refresh()->is_automated);

        $rows = SiteVisit::query()->count();
        $this->ping('pnaaaaaaaaaaaa', 'sayfa', $google);
        $this->ping('pnaaaaaaaaaaaa', 'sure', $google + ['t' => 9, 'h' => 1]);
        $this->assertSame($rows, SiteVisit::query()->count(), 'the crowd is no longer written down');
        $this->ping('pnaaaaaaaaaaaa', 'whatsapp', $google + ['x' => '905551112233']);
        $this->ping('fl000000000001', 'arama', $google);
        $this->ping('dnaaaaaaaaaaaa', 'sayfa', ['s' => ['q' => ['gclid' => 'paid']]]);
        $this->assertSame(604, $visits('hafta'), 'two who reached the business and a paid click count');
        MoxdopServer::tool(ChannelData::class, ['brand_id' => $this->brand->id, 'dataset' => 'site.sources'])->assertOk()->assertSee('"robot_flood_from":["google"]');

        $this->travel(7)->hours();
        $this->ping('nwaaaaaaaaaaaa', 'sayfa', $google);
        $this->assertSame($rows + 3, SiteVisit::query()->count(), 'the crowd has left, visits are written again');
    }

    public function test_the_visits_side_tells_time_pages_hours_devices_campaigns_and_who_came_before(): void
    {
        // An advert visit on a phone: two pages, the second read longer, then WhatsApp.
        $ad = ['p' => '/implant/', 'n' => 'İmplant', 's' => ['r' => '', 'q' => ['gclid' => 'CjwK-2', 'gad_campaignid' => '777'], 'p' => '/implant/', 'm' => 'İmplant', 'b' => 1]];
        $this->ping('v9aaaaaaaaaaaa', 'sayfa', $ad);
        $this->ping('v9aaaaaaaaaaaa', 'sure', ['p' => '/implant/', 't' => 30, 'h' => 1]);
        $this->travel(40)->seconds();
        $this->ping('v9aaaaaaaaaaaa', 'sayfa', ['p' => '/iletisim/', 'n' => 'İletişim']);
        $this->ping('v9aaaaaaaaaaaa', 'sure', ['p' => '/iletisim/', 't' => 60, 'h' => 1]);
        $this->ping('v9aaaaaaaaaaaa', 'sure', ['p' => '/iletisim/', 't' => 9000]); // left open: an hour at most, half an hour in an average
        $this->ping('v9aaaaaaaaaaaa', 'whatsapp', ['p' => '/iletisim/']);
        // A first visit from Google on a computer that leaves after one page, two hours later.
        $this->travel(2)->hours();
        $this->ping('v9bbbbbbbbbbbb', 'sayfa', ['p' => '/implant/', 'n' => 'İmplant', 's' => ['r' => 'https://www.google.com/', 'q' => [], 'p' => '/implant/', 'm' => 'İmplant', 'b' => 0]], 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36');
        $this->ping('v9bbbbbbbbbbbb', 'sure', ['p' => '/implant/', 't' => 10, 'h' => 1]);
        // A site on the older plugin does not say whether the visitor came before, and a robot stays out of everything.
        $this->ping('v9cccccccccccc', 'sayfa', ['s' => ['r' => 'https://www.google.com/']]);
        $this->ping('v9cccccccccccc', 'sure', ['t' => 5, 'h' => 1]);
        $this->ping('v9dddddddddddd', 'sayfa', ['p' => '/robot/']);

        $report = app(SiteAnalyticsReport::class)->for($this->site, 'gun');
        $traffic = $report['traffic'];
        [$ads, $google] = [array_search(TrafficSource::name(TrafficSource::GOOGLE_ADS), $report['sources'], true), array_search(TrafficSource::name('google'), $report['sources'], true)];
        $this->assertIsInt($ads);
        $this->assertIsInt($google);
        $this->assertSame([[18, $ads, 1, 1800, 2, 0, 1], [20, $google, 2, 15, 2, 2, 0]], $traffic['rows'], 'hour, source, visits, seconds, pages, left after one page, reached');
        $this->assertSame([[$ads, 1, 18, 1, 1], [$google, 1, 20, 2, 0]], $traffic['hours'], 'Tuesday, in Turkey time');
        $this->assertSame([[$ads, 0, 1, 1800, 1], [$google, 1, 1, 10, 0], [$google, 0, 1, 5, 0]], $traffic['devices']);
        $this->assertSame([[$ads, 1, 1], [$google, 1, 0]], $traffic['again'], 'the third visit did not say');
        $this->assertSame([['Adı bilinmeyen kampanya (777)', $ads, 1, 1800, 1]], $traffic['campaigns']);
        $this->assertNull($traffic['before'], 'nothing was measured the day before');

        $this->assertSame(['/implant/', '/', '/iletisim/'], array_column($traffic['pages'], 1), 'the page of the robot is not there');
        $views = collect($traffic['views'])->sortBy(fn (array $row): string => $row[0].'.'.$row[1])->values()->all();
        $this->assertContains([0, $ads, 1, 30, 1], $views);
        $this->assertContains([0, $google, 1, 10, 1], $views);
        $this->assertContains([2, $ads, 1, 1800, 1], $views);
        $this->assertStringNotContainsString('CjwK-2', (string) json_encode($report));

        $this->measuredSince('-5 days');
        $this->travel(1)->days();
        $before = app(SiteAnalyticsReport::class)->for($this->site, 'gun')['traffic']['before'];
        $this->assertEqualsCanonicalizing([1, 2], array_column($before, 1), 'the same hours of yesterday, by source');
    }

    public function test_the_calendar_shows_the_chosen_days_and_never_days_before_the_measurement(): void
    {
        $this->contact('taaaaaaaaaaaaa', 'arama', '-40 days');
        $this->contact('tbbbbbbbbbbbbb', 'arama', '-3 days'); // 19 December, 18:00 in Turkey
        $this->contact('tccccccccccccc', 'whatsapp', '-1 day');
        $this->contact('tddddddddddddd', 'whatsapp', '-2 hours');
        $this->measuredSince('-100 days');
        $report = fn (string $period): array => app(SiteAnalyticsReport::class)->for($this->site, $period);
        $reached = fn (string $period): int => array_sum(array_column($report($period)['people'], 4));
        $this->assertSame([1, 1, 3, 3, 3, 1, 4, 4, 4], array_map($reached, AnalyticsPeriod::PRESETS));

        $days = $report('2026-12-19_2026-12-21');
        $this->assertSame(['2026-12-19', '2026-12-21', '19-21 Aralık', 'Önceki 3 günde'], [$days['from'], $days['to'], $days['label'], $days['before_label']]);
        $this->assertSame([['Cmt', '19 Aralık Cumartesi'], ['Paz', '20 Aralık Pazar'], ['Pzt', '21 Aralık Pazartesi']], $days['buckets']);
        $this->assertSame([[0, 0, 0, 1, 1], [2, 0, 0, 0, 1]], $days['people'], 'today is outside the chosen days');
        $this->assertSame(['2026-12-16', '2026-12-18'], $days['compared']);
        $this->assertCount(2, $days['recent']);
        $this->assertCount(24, $report('dun')['buckets'], 'one day is told by the hour');
        $this->assertSame('25 Kas', $report('dort')['buckets'][0][0], 'two months in one chart: the days carry their month');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$report('gecen')['from'], $report('gecen')['to']]);
        $this->assertSame(['2026-10-01', '2026-10-31'], $report('gecen')['compared']);

        // Measured for two days only: the longer choices show those two days instead of empty ones, and say so.
        $this->measuredSince('-1 day');
        $month = $report('ay');
        $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-21', '21-22 Aralık', true, null], [$month['from'], $month['to'], $month['first'], $month['label'], $month['partial'], $month['compared']]);
        $this->assertSame('21 Ara 18:00 - 19:00', $month['buckets'][18][1]);
        $this->assertSame([[18, 0, 0, 0, 1], [40, 0, 0, 0, 1]], $month['people']);

        foreach (['2026-12-21_2026-12-19', '2026-02-30_2026-03-01', '2020-01-01_2026-01-01', 'yarin', '2026-12-01'] as $wrong) {
            $this->assertFalse(AnalyticsPeriod::known($wrong), $wrong);
        }
        $this->actingAs($this->admin());
        $address = fn (string $period): string => route('operator.brand.analytics', ['brand' => $this->brand->id, 'site' => $this->site->id, 'donem' => $period]);
        $this->getJson($address('2026-12-21_2026-12-22'))->assertOk()->assertJsonPath('from', '2026-12-21');
        $this->getJson($address('yarin'))->assertNotFound();
    }

    public function test_the_map_side_reads_the_profiles_of_the_brand_to_the_last_day_google_finished(): void
    {
        $this->travel(3)->days(); // 25 December
        $report = fn (string $period): ?array => app(SiteAnalyticsReport::class)->for($this->site, $period)['map'];
        $this->assertNull($report('ay'), 'a brand without a profile has no map side');

        $cigli = $this->profile('Örnek Klinik Çiğli Şubesi | İmplant', 'Çiğli');
        $bornova = $this->profile('Örnek Klinik Bornova Şubesi', 'Bornova');
        $gone = $this->profile('Örnek Klinik Konak Şubesi', 'Konak');
        $this->mapDay($cigli, '2026-11-01', ['CALL_CLICKS' => 4]);
        $this->mapDay($bornova, '2026-11-01', ['CALL_CLICKS' => 1]);
        $this->mapDay($gone, '2026-10-01', ['CALL_CLICKS' => 50]);
        $this->mapDay($gone, '2026-10-04', ['CALL_CLICKS' => 0]);
        $this->mapDay($cigli, '2026-11-21', ['CALL_CLICKS' => 90]); // later in the month than the days compared with
        $this->mapDay($cigli, '2026-12-01', ['CALL_CLICKS' => 6, 'BUSINESS_DIRECTION_REQUESTS' => 3, 'WEBSITE_CLICKS' => 2, 'BUSINESS_IMPRESSIONS_MOBILE_MAPS' => 40, 'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH' => 10, 'BUSINESS_BOOKINGS' => 7]);
        $this->mapDay($cigli, '2026-12-20', ['CALL_CLICKS' => 5]);
        $this->mapDay($bornova, '2026-12-20', ['CALL_CLICKS' => 1]);
        $this->mapDay($bornova, '2026-12-21', ['CALL_CLICKS' => 9]);
        // Google answers up to the day before it is asked, and its last three days are not finished.
        $this->mapDay($cigli, '2026-12-21', ['CALL_CLICKS' => 1]);
        $this->mapDay($cigli, '2026-12-23', ['CALL_CLICKS' => 0]);
        $this->mapDay($bornova, '2026-12-24', ['CALL_CLICKS' => 0]);

        $map = $report('ay');
        $this->assertSame(['Bornova', 'Konak', 'Çiğli'], array_column($map['places'], 'name'), 'what every name shares is left out');
        $this->assertSame([null, '1 Ekim', null], array_column($map['places'], 'ended'), 'a profile that stopped does not hold the others back');
        $this->assertSame(['2026-10-01', '2026-12-20', '2026-12-01', '2026-12-20'], [$map['first'], $map['last'], $map['from'], $map['to']]);
        $this->assertSame([[0, 2, 6, 3, 2, 50], [19, 0, 1, 0, 0, 0], [19, 2, 5, 0, 0, 0]], collect($map['rows'])->sort()->values()->all());
        $this->assertSame([['2026-11-01', '2026-11-20'], 'Geçen ayın aynı günlerinde'], [$map['compared'], $map['before_label']]);
        $this->assertSame([[0, 1, 0, 0, 0], [2, 4, 0, 0, 0]], collect($map['before'])->sort()->values()->all());
        $this->assertSame(20, array_sum($map['weekdays']));
        $this->assertSame(['1-20 Aralık', '1', '20'], [$map['label'], $map['buckets'][0][0], $map['buckets'][19][0]]);

        $this->assertSame([null, '20 Aralık'], [$report('gun')['rows'], $report('gun')['last_label']], 'days Google has not given yet are missing, not empty');
        $this->assertSame([['2026-12-12', '2026-12-13'], 'Bir hafta önce aynı günlerde'], [$report('hafta')['compared'], $report('hafta')['before_label']]);
        $this->assertNull($report('hepsi')['compared']);
        $this->assertCount(1, $report('2026-12-20_2026-12-20')['buckets'], 'a day has no hours here');
        $this->assertNull($report('2026-11-02_2026-11-20')['compared'], 'the days before are not in every profile');

        $this->mapDay($cigli, '2026-12-26', ['CALL_CLICKS' => 0]);
        $this->mapDay($bornova, '2026-12-26', ['CALL_CLICKS' => 0]);
        $this->travel(2)->days();
        $this->assertSame('2026-12-21', $report('ay')['last'], 'Google is late: a finished day with nothing but zeros is not given yet');
    }

    public function test_the_map_side_counts_reviews_and_names_the_searches_of_the_newest_month(): void
    {
        $asset = $this->profile('Örnek Klinik Çiğli', 'Çiğli', 4.8, 120);
        $this->mapDay($asset, '2026-10-01', ['CALL_CLICKS' => 1]);
        $this->mapDay($asset, '2026-12-20', ['CALL_CLICKS' => 2]);
        $row = $this->mapRow($asset);
        foreach ([['2026-12-05', null], ['2026-12-06', '{"comment":"Teşekkürler"}'], ['2026-10-01', null]] as $i => [$day, $reply]) {
            DB::table('gbp_reviews')->insert($row + ['review_id' => 'r'.$i, 'star_rating' => 'FIVE', 'create_time' => $day.' 10:00:00', 'review_reply' => $reply, 'raw_payload' => '{}']);
        }
        foreach ([['2026-10-01', 'eski arama', 500, null], ['2026-11-01', 'Diş Kliniği', 30, null], ['2026-11-01', 'implant', 80, null], ['2026-11-01', 'nadir arama', null, 15]] as [$month, $word, $n, $under]) {
            DB::table('gbp_search_keywords_monthly')->insert($row + ['month_start' => $month, 'search_keyword' => $word, 'search_keyword_hash' => hash('sha256', $word), 'impressions' => $n, 'threshold' => $under]);
        }

        $map = app(SiteAnalyticsReport::class)->for($this->site, 'ay')['map'];
        $this->assertSame(['name' => 'Örnek Klinik Çiğli', 'ended' => null, 'rating' => 4.8, 'reviews' => 120, 'new' => 2, 'open' => 2], $map['places'][0]);
        $this->assertSame(['month' => 'Kasım 2026', 'list' => ['implant', 'diş kliniği'], 'rows' => [[0, 0, 80], [1, 0, 30]]], $map['words']);
        $this->assertSame(['Merkez', 'Konak, İzmir'], MapReport::names(['Örnek Klinik Merkez', 'Örnek Klinik'], ['Bornova, İzmir', 'Konak, İzmir']), 'a name with nothing left is called by its place');
        $this->assertSame(['Konak Diş Hekimi', 'Diş hekimi (diğer kayıt)'], MapReport::names(['Diş Hekimi', 'Diş hekimi'], ['Konak, İzmir', 'Konak, İzmir'],
            ['Konak Diş Hekimi | Dt. Örnek Hekim', 'Bırakılan Ad | Konak'], 'Dt. Örnek Hekim'), 'a name on Google that the brand gave up is not written');
        $this->assertSame(['Diş Hekimi (diğer kayıt)', 'Diş hekimi (diğer kayıt 2)'], MapReport::names(['Diş Hekimi', 'Diş hekimi'], ['', ''], ['', ''], 'Dt. Örnek Hekim'));
    }

    public function test_a_switched_off_site_is_not_measured(): void
    {
        app(SiteMeters::class)->switch($this->site, false);
        $this->ping('v3aaaaaaaaaaaa', 'sayfa');
        $this->assertSame(0, SiteVisit::query()->count());
        $this->assertSame('off', app(SiteAnalyticsReport::class)->for($this->site, 'ay')['state']);
    }

    public function test_a_visitor_who_comes_back_directly_still_belongs_to_what_brought_them(): void
    {
        $this->ping('v4aaaaaaaaaaaa', 'sayfa', ['s' => ['r' => '', 'q' => [], 'o' => ['r' => '', 'q' => ['gclid' => 'old-click']]]]);
        $visit = SiteVisit::query()->sole();
        $this->assertTrue($visit->source_carried);
        $this->assertSame([TrafficSource::GOOGLE_ADS, null, null], [$visit->source, $visit->click_id, $visit->ip], 'an old ad click is not counted as a new one');
    }

    public function test_a_new_chat_confirms_the_only_press_before_it_and_two_close_presses_stay_as_pressed(): void
    {
        $line = $this->line('+90 555 111 22 33');
        $alone = $this->contact('v5aaaaaaaaaaaa', 'whatsapp', '-50 minutes', '905551112233');
        $first = $this->contact('v5bbbbbbbbbbbb', 'whatsapp', '-20 minutes', '905551112233');
        $second = $this->contact('v5cccccccccccc', 'whatsapp', '-19 minutes', '905551112233');
        $elsewhere = $this->contact('v5dddddddddddd', 'whatsapp', '-48 minutes', '905559998877');
        $this->message($line, 'chat-1', '-47 minutes');
        $this->message($line, 'chat-2', '-15 minutes');
        // An old customer who writes again is not a new contact.
        $this->message($line, 'chat-3', '-2 days');
        $this->message($line, 'chat-3', '-46 minutes');

        $this->assertSame(1, app(ContactMatcher::class)->run((int) $this->brand->id));
        $this->assertSame(SiteVisit::ARRIVED, $alone->fresh()->contact_status);
        $this->assertSame([SiteVisit::TAPPED, SiteVisit::TAPPED, SiteVisit::TAPPED], [$first->fresh()->contact_status, $second->fresh()->contact_status, $elsewhere->fresh()->contact_status]);

        $report = app(SiteAnalyticsReport::class)->for($this->site, 'gun');
        $this->assertSame(['WhatsApp\'a geçti' => 3, 'Mesajı geldi' => 1], array_count_values(array_column($report['recent'], 't')));
    }

    public function test_repeating_ad_clicks_are_listed_with_a_reason_and_a_shared_line_is_left_alone(): void
    {
        foreach (range(1, 4) as $i) {
            $this->adClick('198.51.100.7', 'rival', '-'.$i.' hours', false);
        }
        foreach (range(1, 6) as $i) {
            $this->adClick('192.0.2.46', 'device-'.$i, '-'.$i.' days', true);
        }
        $this->adClick('192.0.2.99', 'once', '-1 hour', true);

        $page = Livewire::actingAs($this->admin())->test(AdClicksSection::class, ['brandId' => $this->brand->id]);
        $page->assertSee('198.51.100.7')->assertSee('Bir günde 4 tıklama, aynı cihaz, sayfada hareket yok')
            ->assertSee('192.0.2.46')->assertSee('Mobil hat, birden çok kişi olabilir')->assertDontSee('192.0.2.99')
            ->assertSet('selected', ['198.51.100.7'])->assertSee('1 adresi engelle');

        $page->call('evidence')->assertFileDownloaded();
        $csv = base64_decode((string) data_get($page->effects, 'download.content'));
        $this->assertSame(5, substr_count($csv, "\n"));
        $this->assertStringContainsString('198.51.100.7', $csv);
        $this->assertStringNotContainsString('192.0.2.46', $csv);

        $page->call('decide', AdClickAddress::BLOCK)->assertSee('1 adres engelleme listesine alındı')->assertSee('Engelleme listesinde');
        $this->assertSame(['198.51.100.7' => AdClickAddress::BLOCK], AdClickAddress::query()->pluck('decision', 'ip')->all());
        $this->assertSame(0, ExternalWriteAction::query()->count(), 'nothing is written to Google Ads');
        $page->call('undo', '198.51.100.7');
        $this->assertSame(0, AdClickAddress::query()->count());
    }

    public function test_the_connector_is_told_whether_and_where_to_report_and_reads_its_own_numbers(): void
    {
        $this->travelBack();
        $told = $this->signed('/api/connectors/wordpress/commands', ['schema_version' => 1, 'installation_id' => self::INSTALLATION, 'plugin_version' => '1.39.0', 'take' => false, 'results' => [], 'site' => []])->assertOk();
        $this->assertSame(['on' => true, 'url' => config('app.url').'/api/site/'.$this->meter->public_key, 'rules' => []], $told->json('data.measurement'));

        $this->ping('v7aaaaaaaaaaaa', 'arama');
        $report = $this->signed('/api/connectors/wordpress/analytics', ['period' => 'gun', 'plugin_version' => '1.39.0'])->assertOk();
        $this->assertSame('gun', $report->json('data.report.period'));
        $this->assertSame(1, $report->json('data.report.people.0.4'));
        $this->assertNotSame('', (string) $report->json('meta.signature'));

        $this->postJson('/api/connectors/wordpress/analytics', ['period' => 'gun'])->assertStatus(401);
    }

    public function test_addresses_leave_after_sixty_days_and_the_way_after_its_own_time(): void
    {
        $this->adClick('198.51.100.7', 'rival', '-61 days', false);
        $this->adClick('198.51.100.8', 'rival', '-10 days', false);
        $old = $this->contact('v8aaaaaaaaaaaa', 'arama', '-200 days');
        SiteVisitStep::query()->create(['site_visit_id' => $old->id, 'kind' => 'arama', 'path' => '/', 'happened_at' => now()->subDays(200)]);
        app(DataRetentionService::class)->runDaily();

        $this->assertSame(['198.51.100.8'], SiteVisit::query()->whereNotNull('ip')->pluck('ip')->all());
        $this->assertSame(3, SiteVisit::query()->count(), 'the counts stay');
        $this->assertSame(0, SiteVisitStep::query()->count());
    }

    public function test_the_brand_tab_shows_its_sites_and_their_numbers_only(): void
    {
        $this->website('ikinci-ornek.com');
        $other = Brand::factory()->create();
        $this->actingAs($this->admin());

        $this->get(route('operator.brand', ['brand' => $this->brand->id, 'tab' => 'analiz']))->assertOk()
            ->assertSee('data-analiz="'.route('operator.brand.analytics', ['brand' => $this->brand->id, 'site' => $this->site->id]).'?donem="', false)->assertSee('ikinci-ornek.com');
        $this->getJson(route('operator.brand.analytics', ['brand' => $this->brand->id, 'site' => $this->site->id, 'donem' => 'hafta']))->assertOk()->assertJsonPath('period', 'hafta');
        $this->getJson(route('operator.brand.analytics', ['brand' => $other->id, 'site' => $this->site->id]))->assertNotFound();

        CoreConnection::query()->update(['config' => ['pairing_state' => WordPressConnectorPairingService::PAIRED, 'plugin_version' => '1.38.2', 'installation_id' => self::INSTALLATION]]);
        Livewire::test(BrandAnalyticsTab::class, ['brandId' => $this->brand->id])->assertSee('Sitedeki eklenti 1.38.2')->assertSee('Site eklentisini aç');
    }

    public function test_the_plugin_page_sends_the_version_and_switches_the_measurement(): void
    {
        Queue::fake();
        $old = $this->website('eski-ornek.com', '1.38.2');
        $demo = $this->website('demo.kralsoftware.com');
        $page = Livewire::actingAs($this->admin())->test(SitePluginPage::class)
            ->assertSee('1 siteyi güncelle')->assertSee('2 / 3 site')->assertSee('eski-ornek.com')->assertSee('Demo siteler');
        $this->assertFalse(app(SiteMeters::class)->for($demo)->is_enabled, 'our own copies are not measured');

        $page->call('sendAll')->assertSee('Güncelleniyor');
        $this->assertSame([$old->id], ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_CONNECTOR_UPDATE)->pluck('digital_asset_id')->all());
        ExternalWriteAction::query()->update(['status' => 'failed', 'error' => 'Site yanıt vermedi']);
        $page->call('$refresh')->assertSee('Güncellenemedi')->assertSee('Site yanıt vermedi');

        $page->call('toggle', $this->site->id)->assertSee('Güncel, ölçüm kapalı');
        $this->assertFalse($this->meter->fresh()->is_enabled);

        $this->actingAs(User::factory()->create(['is_active' => true]))->get(route('operator.settings.site-plugin'))->assertForbidden();
    }

    public function test_the_plugin_never_touches_links_or_messages_and_leaves_editors_out(): void
    {
        $root = base_path('connectors/wordpress/moxdop-connector');
        $script = (string) file_get_contents($root.'/assets/visits.js');
        $class = (string) file_get_contents($root.'/includes/class-moxdop-connector-analytics.php');

        $this->assertStringContainsString('/*settings*/{}', $script);
        $this->assertDoesNotMatchRegularExpression('/setAttribute|\.href\s*=[^=]|\btext=|preventDefault|innerHTML|document\.cookie/', $script);
        $this->assertStringNotContainsStringIgnoringCase('moxdop', $script, 'the page of the site does not name the agency tool');
        $this->assertStringContainsString('from.b = old && old.i ? 1 : 0', $script, 'a browser that was here before says so');
        $this->assertStringContainsString("admin_url('admin-ajax.php')).'&donem='", $class, 'WordPress drops the "=" of an empty value: the period would be lost');
        $this->assertStringContainsString("current_user_can('edit_posts')", $class);
        $this->assertStringContainsString('hash_equals($expected', $class);
        foreach (['analiz.js', 'analiz.css', 'visits.js'] as $file) {
            $this->assertFileExists($root.'/assets/'.$file);
        }
    }

    public function test_a_co_worker_reads_the_counts_without_any_visitor(): void
    {
        $this->contact('c1aaaaaaaaaaaa', 'whatsapp', '-1 hour', '905551112233');
        $this->contact('c2aaaaaaaaaaaa', 'arama', '-1 day', null);
        $this->adClick('203.0.113.9', 'device-1', '-2 hours', true);

        MoxdopServer::tool(ChannelData::class, ['brand_id' => $this->brand->id, 'dataset' => 'site.sources'])->assertOk()
            ->assertSee('"source":"google","visits":2,"people":2,"whatsapp":1,"arama":1,"form":0,"arrived":0')->assertSee('"source":"google_ads","visits":1,"people":0')
            ->assertDontSee('203.0.113.9')->assertDontSee('905551112233');
        MoxdopServer::tool(ChannelData::class, ['brand_id' => $this->brand->id, 'dataset' => 'site.days'])->assertOk()->assertSee('"day":"2026-12-22","visits":2')->assertSee('"day":"2026-12-21","visits":1');
        MoxdopServer::tool(ChannelData::class, ['brand_id' => Brand::factory()->create()->id, 'dataset' => 'site.days'])->assertOk()->assertSee('"rows":[]');
    }

    private function website(string $domain, string $version = '1.42.0'): DigitalAsset
    {
        $site = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'cms' => 'wordpress', 'name' => $domain, 'domain' => $domain, 'primary_url' => 'https://'.$domain.'/']);
        $connection = CoreConnection::factory()->create([
            'digital_asset_id' => $site->id, 'type' => WordPressConnectorPairingService::CONNECTION_TYPE, 'enabled' => true,
            'config' => ['pairing_state' => WordPressConnectorPairingService::PAIRED, 'plugin_version' => $version, 'installation_id' => self::INSTALLATION],
        ]);
        CoreConnectionCredential::factory()->create(['connection_id' => $connection->id, 'encrypted_payload' => ['client_id' => 'client-'.$domain, 'shared_secret' => self::SECRET]]);

        return $site;
    }

    private function profile(string $name, string $area, ?float $rating = null, ?int $reviews = null): DigitalAsset
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => 'active', 'name' => 'İşletme Profili · '.$name]);
        $google = CoreIntegration::query()->where('provider', 'google')->first() ?? CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE]);
        $resource = CoreExternalResource::factory()->create(['integration_id' => $google->id, 'provider' => 'google', 'resource_type' => 'google_business_profile', 'external_id' => 'accounts/1/locations/'.$asset->id, 'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => 'google_business_profile', 'status' => CoreAssetBinding::STATUS_ACTIVE]);
        $snapshot = $this->mapRow($asset);
        unset($snapshot['collected_at']);
        DB::table('gbp_location_snapshots')->insert($snapshot + ['title' => $name, 'storefront_address' => json_encode(['locality' => $area]), 'average_rating' => $rating, 'total_review_count' => $reviews, 'captured_at' => now()]);

        return $asset;
    }

    /** @return array<string, mixed> the columns every collected Maps row has */
    private function mapRow(DigitalAsset $asset): array
    {
        return ['digital_asset_id' => $asset->id, 'external_resource_id' => (int) CoreAssetBinding::query()->where('digital_asset_id', $asset->id)->value('external_resource_id'),
            'run_id' => $asset->id, 'location_name' => 'locations/'.$asset->id, 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }

    /** @param  array<string, int>  $values */
    private function mapDay(DigitalAsset $asset, string $day, array $values): void
    {
        foreach ($values as $metric => $value) {
            DB::table('gbp_performance_daily')->insert($this->mapRow($asset) + ['reporting_date' => $day, 'metric' => $metric, 'value' => $value]);
        }
    }

    private function measuredSince(string $when): void
    {
        $this->meter->fresh()->forceFill(['first_visit_at' => CarbonImmutable::now()->modify($when)])->save();
    }

    private function admin(): User
    {
        $this->seed(RoleAndPermissionSeeder::class);

        return tap(User::factory()->create(['is_active' => true]), fn (User $user) => $user->assignRole(Roles::ADMIN));
    }

    /** @param  array<string, mixed>  $extra */
    private function ping(string $visit, string $event, array $extra = [], string $agent = self::PHONE_BROWSER, string $origin = 'https://example.com', ?string $key = null): void
    {
        $this->call('POST', '/api/site/'.($key ?? $this->meter->public_key), [], [], [], [
            'CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => $origin, 'HTTP_USER_AGENT' => $agent, 'REMOTE_ADDR' => '203.0.113.9',
        ], (string) json_encode($extra + ['v' => $visit, 'e' => $event, 'p' => '/', 'n' => 'Ana sayfa', 'w' => 390, 's' => ['r' => '', 'q' => [], 'p' => '/', 'm' => 'Ana sayfa']]))->assertNoContent();
    }

    private function contact(string $key, string $kind, string $when, ?string $target = null): SiteVisit
    {
        $at = CarbonImmutable::now()->modify($when);

        return SiteVisit::query()->create(['digital_asset_id' => $this->site->id, 'visit_key' => $key, 'source' => 'google', 'entry_path' => '/', 'device' => 'telefon', 'contact_kind' => $kind,
            'contact_status' => SiteVisit::TAPPED, 'contact_target' => $target, 'contacted_at' => $at, 'started_at' => $at, 'last_at' => $at]);
    }

    private function adClick(string $ip, string $device, string $when, bool $human): void
    {
        $at = CarbonImmutable::now()->modify($when);
        SiteVisit::query()->create(['digital_asset_id' => $this->site->id, 'visit_key' => Str::lower(Str::random(20)), 'source' => 'google_ads', 'entry_path' => '/', 'device' => 'telefon', 'ad_network' => 'google',
            'click_id' => Str::random(20), 'ip' => $ip, 'device_key' => $device, 'is_human' => $human, 'seconds' => 2, 'started_at' => $at, 'last_at' => $at]);
    }

    private function line(string $label): PanelChannel
    {
        $id = DB::table('panel_channels')->insertGetId(['brand_id' => $this->brand->id, 'channel' => 'whatsapp', 'status' => 'connected', 'external_id' => '1', 'label' => $label, 'created_at' => now(), 'updated_at' => now()]);

        return PanelChannel::withoutGlobalScopes()->findOrFail($id);
    }

    private function message(PanelChannel $line, string $chat, string $when): void
    {
        $at = CarbonImmutable::now()->modify($when);
        $values = ['brand_id' => $this->brand->id, 'channel' => 'whatsapp', 'contact_key' => $chat];
        DB::table('panel_conversations')->updateOrInsert($values, ['last_message_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('panel_messages')->insert(['brand_id' => $this->brand->id, 'conversation_id' => DB::table('panel_conversations')->where($values)->value('id'), 'external_id' => $chat.$when, 'outgoing' => false,
            'sent_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param  array<string, mixed>  $payload */
    private function signed(string $path, array $payload): TestResponse
    {
        Cache::flush();
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac('sha256', implode("\n", ['POST', $path, '', $timestamp, $nonce, hash('sha256', $body)]), self::SECRET);

        return $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_MOXDOP_INSTALLATION' => self::INSTALLATION, 'HTTP_X_MOXDOP_CLIENT' => 'client-example.com',
            'HTTP_X_MOXDOP_TIMESTAMP' => $timestamp, 'HTTP_X_MOXDOP_NONCE' => $nonce, 'HTTP_X_MOXDOP_SIGNATURE' => $signature,
        ], $body);
    }
}
