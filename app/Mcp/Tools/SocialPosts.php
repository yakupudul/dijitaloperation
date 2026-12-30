<?php

namespace App\Mcp\Tools;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Services\Social\SocialPlanner;
use App\Services\Social\SocialScreen;
use App\Services\Social\SocialTrendWatch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Throwable;

#[Description('Moximu\'s own social media plan (Instagram, Facebook, LinkedIn; ADR-083). action=list: accounts, stock (days of ready posts per line; write the low ones first), what social brought to sales in 28 days, upcoming and recent posts with channel results. action=draft: adds a post as a DRAFT (never published before the operator approves it on /sosyal): kind image | carousel (2-10 files, in order) | reels (mp4) | story | text (no media: only threads_text and / or linkedin_text, goes to Threads / LinkedIn at exactly its publish_at, never to Instagram or Facebook); media = files as https URLs or base64; caption = Instagram+Facebook text; threads_text (optional; Threads gets the post only when given, as a text post of at most 500 characters written for Threads, not the caption); linkedin_text (optional; LinkedIn gets it only when given; once the LinkedIn page is connected on /sosyal it is published there automatically with the post\'s media (a carousel as one document people swipe through, named after the first line of linkedin_text), otherwise it waits as copy-and-open; write it as a separate corporate LinkedIn text, not the Instagram caption); publish_at in Istanbul time "Y-m-d H:i"; ai_label=true when the file carries a realistic AI voice or picture (image, carousel, reels): Instagram shows its own AI label, and the post does not go to Facebook, which has no label field for a new post. action=update: change caption / linkedin_text / threads_text / publish_at / ai_label of a draft or approved post (a changed publish_at fixes the date; otherwise an approved post takes the next free day of the operator\'s posting plan, one a day, in line order, so the draft\'s publish_at is only a proposal). action=delete: remove a draft. action=trends: the watched Instagram accounts and their posts of the last three weeks that got at least twice that account\'s usual likes+comments (a fresh reading through the official API; give watch = user names to replace the watch list first). Rules: corporate plain Turkish, no MoxDOP name, no guarantees, numbers only from recorded results, no AI images.')]
class SocialPosts extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['list', 'draft', 'update', 'delete', 'trends'])],
            'id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(SocialPost::KINDS)],
            'pillar' => ['nullable', Rule::in(SocialPost::PILLARS)],
            'title' => ['nullable', 'string', 'max:190'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'linkedin_text' => ['nullable', 'string', 'max:3000'],
            'threads_text' => ['nullable', 'string', 'max:500'],
            'personal_text' => ['nullable', 'string', 'max:3000'],
            'publish_at' => ['nullable', 'date'],
            'source_url' => ['nullable', 'string', 'max:1000'],
            'ai_label' => ['nullable', 'boolean'],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => [Rule::in(SocialAccount::PLATFORMS)],
            'watch' => ['nullable', 'array', 'max:60'],
            'watch.*' => ['string', 'max:120'],
            'media' => ['nullable', 'array', 'max:10'],
            'media.*.url' => ['nullable', 'string', 'max:2000'],
            'media.*.base64' => ['nullable', 'string'],
            'media.*.name' => ['nullable', 'string', 'max:120'],
        ]);
        $planner = app(SocialPlanner::class);

        try {
            return match ($validated['action']) {
                'list' => Response::json($this->listing()),
                'draft' => $this->draft($planner, $validated),
                'update' => $this->update($planner, $validated),
                'delete' => $this->remove($planner, $validated),
                'trends' => $this->trends($validated),
            };
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }
    }

    /** @param  array<string, mixed>  $v */
    private function draft(SocialPlanner $planner, array $v): Response
    {
        if (($v['kind'] ?? null) === null || ($v['publish_at'] ?? null) === null || (($v['media'] ?? []) === [] && $v['kind'] !== 'text')) {
            return Response::error('draft için kind, publish_at ve media gerekir (kind=text medya istemez).');
        }
        $files = [];
        foreach ($v['media'] ?? [] as $i => $item) {
            if (is_string($item['base64'] ?? null) && $item['base64'] !== '') {
                $bytes = base64_decode(preg_replace('#^data:[^,]+,#', '', $item['base64']) ?? '', true);
                if ($bytes === false) {
                    return Response::error('media['.$i.'] base64 çözülemedi.');
                }
                $files[] = ['bytes' => $bytes, 'name' => (string) ($item['name'] ?? 'dosya-'.($i + 1).'.png')];
            } elseif (is_string($item['url'] ?? null)) {
                $files[] = $planner->download($item['url']);
            }
        }
        $post = $planner->create([
            'kind' => $v['kind'], 'pillar' => $v['pillar'] ?? null, 'title' => $v['title'] ?? null, 'caption' => $v['caption'] ?? null,
            'linkedin_text' => $v['linkedin_text'] ?? null, 'threads_text' => $v['threads_text'] ?? null, 'personal_text' => $v['personal_text'] ?? null, 'publish_at' => $v['publish_at'], 'source_url' => $v['source_url'] ?? null,
            'created_by' => 'claude', 'platforms' => $v['platforms'] ?? null, 'ai_label' => $v['ai_label'] ?? false,
        ], $files);

        return Response::text('Taslak #'.$post->id.' eklendi ('.$post->targets->count().' kanal); operatörün /sosyal ekranında onayını bekliyor.');
    }

    /** @param  array<string, mixed>  $v */
    private function update(SocialPlanner $planner, array $v): Response
    {
        $post = SocialPost::query()->find($v['id'] ?? 0);
        if (! $post instanceof SocialPost) {
            return Response::error('Gönderi bulunamadı.');
        }
        $planner->edit($post, array_intersect_key($v, array_flip(['caption', 'linkedin_text', 'threads_text', 'personal_text', 'publish_at', 'title', 'ai_label'])));

        return Response::text('Gönderi #'.$post->id.' güncellendi.');
    }

    /** @param  array<string, mixed>  $v */
    private function remove(SocialPlanner $planner, array $v): Response
    {
        $post = SocialPost::query()->find($v['id'] ?? 0);
        if (! $post instanceof SocialPost) {
            return Response::error('Gönderi bulunamadı.');
        }
        $planner->delete($post);

        return Response::text('Gönderi #'.$v['id'].' silindi.');
    }

    /** @param  array<string, mixed>  $v */
    private function trends(array $v): Response
    {
        $watch = app(SocialTrendWatch::class);
        if (is_array($v['watch'] ?? null)) {
            $watch->save($v['watch']);
        }

        return Response::json(['watching' => $watch->accounts()] + $watch->reading(true));
    }

    /** @return array<string, mixed> */
    private function listing(): array
    {
        $tz = SocialPlanner::TIMEZONE;
        $row = fn (SocialPost $p): array => [
            'id' => $p->id, 'kind' => $p->kind, 'pillar' => $p->pillar, 'title' => $p->title, 'status' => $p->status, 'fixed_date' => (bool) $p->pinned, 'ai_label' => (bool) $p->ai_label,
            'publish_at' => $p->publish_at->timezone($tz)->format('Y-m-d H:i'), 'caption' => $p->caption, 'linkedin_text' => $p->linkedin_text, 'threads_text' => $p->threads_text, 'personal_text' => $p->personal_text,
            'media' => array_map(fn (array $m): string => $m['url'], $p->mediaItems()), 'created_by' => $p->created_by,
            'channels' => $p->targets->map(fn (SocialPostTarget $t): array => [
                'platform' => $t->account?->platform, 'status' => $t->status, 'permalink' => $t->permalink, 'error' => $t->error, 'insights' => $t->insights, 'insights_at' => $t->insights_at?->toIso8601String(),
            ])->values()->all(),
        ];

        return [
            'accounts' => SocialAccount::query()->get()->map(fn (SocialAccount $a): array => [
                'platform' => $a->platform, 'name' => $a->displayName(), 'enabled' => $a->enabled, 'automatic' => ! $a->isManual(),
                'inbox_synced_at' => data_get($a->meta, 'inbox_synced_at'), 'inbox_dm_seen' => data_get($a->meta, 'inbox_dm_seen'), 'inbox_token_scopes' => data_get($a->meta, 'inbox_token_scopes'), 'inbox_errors' => data_get($a->meta, 'inbox_errors', []),
            ])->all(),
            // Days of ready posts per line; a line marked low is written first.
            'stock' => rescue(fn (): array => app(SocialScreen::class)->stock(), [], false),
            'sales_28d' => rescue(fn (): array => app(SocialScreen::class)->sales(28), [], false),
            'upcoming' => SocialPost::query()->where('publish_at', '>=', now()->subDay())->with('targets.account')->orderBy('publish_at')->limit(60)->get()->map($row)->all(),
            'recent' => SocialPost::query()->where('publish_at', '<', now()->subDay())->with('targets.account')->orderByDesc('publish_at')->limit(30)->get()->map($row)->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'draft', 'update', 'delete', 'trends'])->required(),
            'id' => $schema->integer()->description('Post id for update / delete.'),
            'kind' => $schema->string()->enum(SocialPost::KINDS)->description('draft: image | carousel | reels | story | text'),
            'pillar' => $schema->string()->enum(SocialPost::PILLARS)->description('rehber | vaka | gundem | anlatim | guven'),
            'title' => $schema->string()->description('Short internal label shown on the approval card.'),
            'caption' => $schema->string()->description('Instagram + Facebook text (with hashtags).'),
            'linkedin_text' => $schema->string()->description('LinkedIn text; omit to skip LinkedIn.'),
            'personal_text' => $schema->string()->description('Text for the owner\'s own LinkedIn profile, in his first-person voice (not the company page text); the profile gets the post only when given. Omit to skip.'),
            'threads_text' => $schema->string()->description('Threads text (its own short conversational text, at most 500 characters; published as a text post); omit to skip Threads.'),
            'publish_at' => $schema->string()->description('Istanbul time, "Y-m-d H:i".'),
            'source_url' => $schema->string()->description('The site page the post is based on.'),
            'ai_label' => $schema->boolean()->description('true when the file carries a realistic AI voice or picture: Instagram labels the post and Facebook is left out. Only image, carousel and reels.'),
            'platforms' => $schema->array()->items($schema->string()->enum(SocialAccount::PLATFORMS))->description('Only these channels (default: every enabled account that fits).'),
            'watch' => $schema->array()->items($schema->string())->description('trends: Instagram user names to watch (replaces the list).'),
            'media' => $schema->array()->items($schema->object(fn (JsonSchema $row): array => [
                'url' => $row->string()->description('https URL of a JPG/PNG/MP4'),
                'base64' => $row->string()->description('File content in base64 (instead of url)'),
                'name' => $row->string()->description('File name with extension'),
            ]))->description('Files in order (carousel: 2-10).'),
        ];
    }
}
