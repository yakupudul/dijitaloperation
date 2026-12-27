<?php

namespace Tests\Feature\Site;

use App\Ai\Agents\Site\MemberTextCheckAgent;
use App\Models\CoreConnection;
use App\Models\CoreConnectionCredential;
use App\Models\CoreIntegration;
use App\Models\DigitalAsset;
use App\Services\Ai\AiBudget;
use App\Services\Integrations\WordPress\WordPressConnectorPairingService;
use App\Services\Prompts\PromptRegistry;
use App\Services\Site\MemberTextCheck;
use App\Support\Ai\AiRouteKeys;
use App\Support\Integrations\WordPress\WordPressConnectorCanonicalJson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Üye yazısı (yakup, 2026-12-26: "sistemin algoritması öyle bir kurulmalı ki editöre gerek kalmasın"): a writing
 * site's publishing gate asks whether a member's text breaks its content rules; the answer is signed, the same text is
 * read once, and without a verdict the site is told so instead of getting a guess.
 */
final class MemberTextCheckTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'member-text-test-secret-0123456789abcdefghij';

    private const string INSTALLATION = '7c9e6679-7425-40de-944b-e07fc1f90ae7';

    private const string PATH = '/api/connectors/wordpress/text-check';

    private DigitalAsset $site;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['moxdop.anthropic.api_key' => 'test-anthropic-value']);
        CoreIntegration::factory()->anthropic()->create(['status' => CoreIntegration::STATUS_ACTIVE]);
        $this->site = DigitalAsset::factory()->create(['type' => 'website', 'cms' => 'wordpress', 'name' => 'yazi-sitesi.com', 'domain' => 'yazi-sitesi.com', 'primary_url' => 'https://www.yazi-sitesi.com/']);
        $connection = CoreConnection::factory()->create([
            'digital_asset_id' => $this->site->id, 'type' => WordPressConnectorPairingService::CONNECTION_TYPE, 'enabled' => true,
            'config' => ['pairing_state' => WordPressConnectorPairingService::PAIRED, 'plugin_version' => '1.42.1', 'installation_id' => self::INSTALLATION],
        ]);
        CoreConnectionCredential::factory()->create(['connection_id' => $connection->id, 'encrypted_payload' => ['client_id' => 'client-yazi-sitesi.com', 'shared_secret' => self::SECRET]]);
    }

    public function test_the_site_gets_a_signed_verdict_and_the_same_text_is_read_once(): void
    {
        $asked = [];
        MemberTextCheckAgent::fake(function (string $prompt) use (&$asked): array {
            $asked[] = json_decode(substr($prompt, strpos($prompt, '{')), true);

            return ['verdict' => 'violation', 'rule' => 'insult', 'sensitive' => false, 'note' => "Metin adı geçen bir kişiyi aşağılıyor.\n<b>Düzelt</b>"];
        });
        $payload = ['kind' => 'post', 'genre' => 'deneme', 'title' => 'Komşum', 'text' => "<p>Birinci  paragraf.</p>\nİkinci satır."];

        $response = $this->signed($payload)->assertOk()
            ->assertJsonPath('data', ['verdict' => 'violation', 'rule' => 'insult', 'sensitive' => false, 'note' => 'Metin adı geçen bir kişiyi aşağılıyor. Düzelt']);
        $meta = $response->json('meta');
        $this->assertSame(hash_hmac('sha256', implode("\n", [(string) $meta['server_time'], $meta['request_nonce'], hash('sha256', WordPressConnectorCanonicalJson::encode($response->json('data')))]), self::SECRET), $meta['signature']);
        $this->assertSame([['kind' => 'post', 'genre' => 'deneme', 'title' => 'Komşum', 'text' => "Birinci paragraf.\nİkinci satır."]], $asked, 'only the text travels, tags stripped, line breaks kept');

        $this->signed($payload)->assertOk()->assertJsonPath('data.rule', 'insult');
        $this->assertCount(1, $asked, 'the same text is not paid for twice');
    }

    public function test_a_passing_text_carries_no_rule_and_a_self_harm_theme_is_marked(): void
    {
        MemberTextCheckAgent::fake(fn (): array => ['verdict' => 'ok', 'rule' => 'other', 'sensitive' => true, 'note' => 'Gerek yok.']);

        $this->signed(['kind' => 'post', 'genre' => 'şiir', 'title' => 'Gece', 'text' => 'Dizeler.', 'part' => 2, 'parts' => 3])->assertOk()
            ->assertJsonPath('data', ['verdict' => 'ok', 'rule' => 'none', 'sensitive' => true, 'note' => '']);
    }

    public function test_a_topic_title_alone_is_enough_and_an_empty_or_too_long_text_is_refused(): void
    {
        MemberTextCheckAgent::fake(fn (): array => ['verdict' => 'violation', 'rule' => 'private_person', 'sensitive' => false, 'note' => 'Başlık özel bir kişinin adı.']);

        $this->signed(['kind' => 'topic', 'title' => 'ahmet yılmaz'])->assertOk()->assertJsonPath('data.rule', 'private_person');
        $this->signed(['kind' => 'post'])->assertStatus(422);
        $this->signed(['kind' => 'letter', 'text' => 'Metin'])->assertStatus(422);
        $this->signed(['kind' => 'post', 'text' => str_repeat('a', MemberTextCheck::TEXT_LIMIT + 1)])->assertStatus(422);
    }

    public function test_without_a_verdict_the_site_is_told_so(): void
    {
        MemberTextCheckAgent::fake(fn (): array => throw new RuntimeException('provider down'));
        $this->signed(['kind' => 'comment', 'text' => 'Bir yorum.'])->assertStatus(503);

        MemberTextCheckAgent::fake(fn (): array => ['verdict' => 'maybe', 'rule' => 'none', 'sensitive' => false, 'note' => '']);
        $this->signed(['kind' => 'comment', 'text' => 'Başka bir yorum.'])->assertStatus(503);

        MemberTextCheckAgent::fake(fn (): array => ['verdict' => 'ok', 'rule' => 'none', 'sensitive' => false, 'note' => '']);
        $this->signed(['kind' => 'comment', 'text' => 'Başka bir yorum.'])->assertOk()->assertJsonPath('data.verdict', 'ok');
    }

    public function test_a_site_that_asks_in_a_loop_stops_at_its_day_limit(): void
    {
        MemberTextCheckAgent::fake(fn (): array => $this->fail('the day limit is checked before the provider'));
        Cache::put(MemberTextCheck::counterKey((int) $this->site->id), MemberTextCheck::DAILY_PER_SITE, now()->addDay());

        $this->signed(['kind' => 'post', 'title' => 'Yeni', 'text' => 'Metin.'])->assertStatus(503);
    }

    public function test_the_check_runs_with_nobody_clicking_whichever_provider_it_is_given_to(): void
    {
        config(['moxdop-ai-pricing.automatic_areas' => ['queries']]);
        $this->assertTrue(AiBudget::isAutomatic(), 'a call from a site has no operator behind it');
        app(PromptRegistry::class)->current(AiRouteKeys::SITE_MEMBER_TEXT_CHECK)->forceFill(['model' => 'openai:gpt-5.5-mini'])->save();

        $this->assertTrue(AiBudget::automaticAllowed(AiRouteKeys::SITE_MEMBER_TEXT_CHECK));
    }

    public function test_an_unsigned_call_or_a_wrong_secret_is_refused(): void
    {
        MemberTextCheckAgent::fake(fn (): array => $this->fail('an unsigned text is never read'));

        $this->postJson(self::PATH, ['kind' => 'post', 'text' => 'Metin.'])->assertStatus(401);
        $this->signed(['kind' => 'post', 'text' => 'Metin.'], 'another-secret-0123456789abcdefghijklmnopqrs')->assertStatus(401);
    }

    /** @param  array<string, mixed>  $payload */
    private function signed(array $payload, string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac('sha256', implode("\n", ['POST', self::PATH, '', $timestamp, $nonce, hash('sha256', $body)]), $secret);

        return $this->call('POST', self::PATH, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_MOXDOP_INSTALLATION' => self::INSTALLATION, 'HTTP_X_MOXDOP_CLIENT' => 'client-yazi-sitesi.com',
            'HTTP_X_MOXDOP_TIMESTAMP' => $timestamp, 'HTTP_X_MOXDOP_NONCE' => $nonce, 'HTTP_X_MOXDOP_SIGNATURE' => $signature,
        ], $body);
    }
}
