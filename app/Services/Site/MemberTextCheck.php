<?php

namespace App\Services\Site;

use App\Ai\Agents\Site\MemberTextCheckAgent;
use App\Models\DigitalAsset;
use Illuminate\Support\Facades\Cache;

/**
 * Üye yazısı (yakup, 2026-12-26: a writing site without an editor): the site's publishing gate asks whether a text a
 * member wants to publish breaks its content rules. One call per text and part, the same text is never read twice,
 * and a site that asks in a loop stops at its day's limit. Only the text travels: no member name, e-mail or address.
 */
final class MemberTextCheck
{
    public const array KINDS = ['post', 'topic', 'comment', 'critique'];

    /** Characters of one part; a longer text is sent by the site in parts. */
    public const int TEXT_LIMIT = 20000;

    /** Calls one site may spend in a day (cached verdicts do not count). */
    public const int DAILY_PER_SITE = 400;

    private const string CACHE = 'member-text-check:';

    public function __construct(private readonly SiteAi $ai) {}

    /**
     * @param  array{kind: string, genre?: ?string, title?: ?string, text?: ?string, part?: ?int, parts?: ?int}  $input
     * @return array{verdict: string, rule: string, sensitive: bool, note: string}|null null: no verdict now (the provider, the budget or the day's limit); the site decides what waits
     */
    public function verdict(DigitalAsset $site, array $input): ?array
    {
        $pack = self::pack($input);
        $key = self::CACHE.$site->id.':'.hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        $known = Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        if (! $this->room($site)) {
            return null;
        }
        $result = $this->ai->run(new MemberTextCheckAgent, $pack, 25);
        $answer = $result['status'] === 'ready' ? $result['data'] : [];
        if (! in_array($answer['verdict'] ?? null, MemberTextCheckAgent::VERDICTS, true) || ! is_bool($answer['sensitive'] ?? null)) {
            return null;
        }
        $violation = $answer['verdict'] === 'violation';
        $rule = in_array($answer['rule'] ?? null, MemberTextCheckAgent::RULES, true) && $answer['rule'] !== 'none' ? (string) $answer['rule'] : 'other';
        $verdict = [
            'verdict' => (string) $answer['verdict'],
            'rule' => $violation ? $rule : 'none',
            'sensitive' => $answer['sensitive'],
            'note' => $violation ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($answer['note'] ?? '')))), 0, 200) : '',
        ];
        Cache::put($key, $verdict, now()->addDays(7));

        return $verdict;
    }

    public static function counterKey(int $siteId): string
    {
        return self::CACHE.'day:'.$siteId.':'.now()->toDateString();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function pack(array $input): array
    {
        $plain = static fn (mixed $value): string => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', strip_tags((string) $value)));
        $pack = [
            'kind' => in_array($input['kind'] ?? null, self::KINDS, true) ? (string) $input['kind'] : 'post',
            'genre' => mb_substr($plain($input['genre'] ?? ''), 0, 40),
            'title' => mb_substr($plain($input['title'] ?? ''), 0, 300),
            'text' => mb_substr($plain($input['text'] ?? ''), 0, self::TEXT_LIMIT),
        ];
        $parts = (int) ($input['parts'] ?? 1);
        if ($parts > 1) {
            $pack += ['part' => max(1, min($parts, (int) ($input['part'] ?? 1))), 'parts' => $parts];
        }

        return $pack;
    }

    private function room(DigitalAsset $site): bool
    {
        $key = self::counterKey((int) $site->id);
        Cache::add($key, 0, now()->addDay());

        return (int) Cache::increment($key) <= self::DAILY_PER_SITE;
    }
}
