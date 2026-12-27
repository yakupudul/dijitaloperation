<?php

namespace App\Ai\Agents\Site;

use App\Support\Ai\AiRouteKeys;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * `site.member_text_check` (Üye yazısı): one text a member of a writing site wants to publish, read against the site's
 * content rules. It never writes or corrects; it says whether the text breaks a rule, which one, and whether the text
 * deals with self-harm (the site then shows a support line under it).
 */
final class MemberTextCheckAgent extends SiteAgent
{
    public const array VERDICTS = ['ok', 'violation'];

    public const array RULES = ['none', 'adult', 'hate', 'insult', 'promotion', 'private_person', 'other'];

    public function promptOperation(): string
    {
        return AiRouteKeys::SITE_MEMBER_TEXT_CHECK;
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'verdict' => $schema->string()->enum(self::VERDICTS)->required(),
            'rule' => $schema->string()->enum(self::RULES)->required(),
            'sensitive' => $schema->boolean()->required(),
            'note' => $schema->string()->required(),
        ];
    }
}
