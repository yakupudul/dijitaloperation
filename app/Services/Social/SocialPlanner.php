<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Creates and changes planned social posts (ADR-083). Media are kept on the public disk because Instagram and Facebook
 * fetch them by URL; images are stored as JPEG (Instagram accepts only JPEG). Channels: every enabled account that
 * fits the kind; LinkedIn only when a LinkedIn text is given and never for a story.
 */
class SocialPlanner
{
    public const string TIMEZONE = 'Europe/Istanbul';

    public const int MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    public const int MAX_VIDEO_BYTES = 100 * 1024 * 1024;

    /**
     * @param  array{kind: string, caption?: ?string, linkedin_text?: ?string, threads_text?: ?string, pillar?: ?string, title?: ?string, source_url?: ?string, publish_at: string|CarbonInterface, created_by?: string, platforms?: ?list<string>, ai_label?: ?bool}  $data
     * @param  list<array{bytes: string, name: string}>  $files
     */
    public function create(array $data, array $files): SocialPost
    {
        $kind = (string) $data['kind'];
        if (! in_array($kind, SocialPost::KINDS, true)) {
            throw new InvalidArgumentException('Geçersiz gönderi türü.');
        }
        if ($kind === 'text') {
            // A text post lives on Threads and LinkedIn only; it waits in its own line (the text hours of Paylaşım düzeni), not in the Instagram line.
            if (trim((string) ($data['threads_text'] ?? '')) === '' && trim((string) ($data['linkedin_text'] ?? '')) === '' && trim((string) ($data['personal_text'] ?? '')) === '') {
                throw new InvalidArgumentException('Metin gönderisi için Threads ya da LinkedIn metni gerekir.');
            }
            $files = [];
        } elseif ($files === []) {
            throw new InvalidArgumentException('En az bir görsel ya da video gerekir.');
        }
        if ($kind === 'carousel' && (count($files) < 2 || count($files) > 10)) {
            throw new InvalidArgumentException('Kaydırmalı gönderi 2-10 dosya ister.');
        }
        $aiLabel = $this->aiLabel($kind, $data['ai_label'] ?? false);
        $publishAt = $data['publish_at'] instanceof CarbonInterface
            ? Carbon::instance($data['publish_at'])
            : Carbon::parse((string) $data['publish_at'], self::TIMEZONE);

        return DB::transaction(function () use ($data, $files, $kind, $publishAt, $aiLabel): SocialPost {
            $post = SocialPost::query()->create([
                'brand_id' => SocialAccount::query()->whereNotNull('brand_id')->value('brand_id'),
                'kind' => $kind,
                'pillar' => in_array($data['pillar'] ?? null, SocialPost::PILLARS, true) ? $data['pillar'] : null,
                'title' => isset($data['title']) ? Str::limit(trim((string) $data['title']), 190, '') : null,
                'caption' => $this->clean($data['caption'] ?? null, 2200),
                'linkedin_text' => $this->clean($data['linkedin_text'] ?? null, 3000),
                'threads_text' => $this->clean($data['threads_text'] ?? null, 1000),
                'personal_text' => $this->clean($data['personal_text'] ?? null, 3000),
                'source_url' => $data['source_url'] ?? null,
                'publish_at' => $publishAt->utc(),
                'ai_label' => $aiLabel,
                'media' => [],
                'status' => SocialPost::DRAFT,
                'created_by' => $data['created_by'] ?? 'operator',
            ]);
            $media = [];
            foreach (array_values($files) as $i => $file) {
                $media[] = $this->storeFile($post, $i, $file['bytes'], $file['name']);
            }
            if ($kind === 'reels' && ! collect($media)->contains(fn (array $m): bool => $m['type'] === 'video')) {
                throw new InvalidArgumentException('Reels için video gerekir.');
            }
            $post->update(['media' => $media]);
            $this->syncTargets($post, $data['platforms'] ?? null);

            return $post->fresh(['targets.account']);
        });
    }

    /** @return array{bytes: string, name: string} */
    public function download(string $url): array
    {
        if (! preg_match('#^https://#i', $url)) {
            throw new InvalidArgumentException('Dosya adresi https olmalı.');
        }
        $response = Http::timeout(60)->get($url);
        if ($response->failed()) {
            throw new InvalidArgumentException('Dosya indirilemedi: '.$url);
        }

        return ['bytes' => $response->body(), 'name' => basename((string) parse_url($url, PHP_URL_PATH)) ?: 'dosya'];
    }

    /** @param  list<string>|null  $platforms */
    public function syncTargets(SocialPost $post, ?array $platforms = null): void
    {
        $accounts = SocialAccount::query()->where('enabled', true)->get()->filter(function (SocialAccount $a) use ($post, $platforms): bool {
            if ($platforms !== null && ! in_array($a->platform, $platforms, true)) {
                return false;
            }
            if ($post->kind === 'text' && ! in_array($a->platform, [SocialAccount::LINKEDIN, SocialAccount::THREADS, SocialAccount::LINKEDIN_PERSONAL], true)) {
                return false;
            }
            if ($post->ai_label && $a->platform === SocialAccount::FACEBOOK) {
                // Facebook has no AI label field for a new post, so a labelled post would appear there without its label.
                return false;
            }
            if ($a->platform === SocialAccount::LINKEDIN_PERSONAL) {
                // The owner's profile gets a post only with its own text, written in his voice.
                return $post->kind !== 'story' && trim((string) $post->personal_text) !== '';
            }
            if ($a->platform === SocialAccount::LINKEDIN) {
                return $post->kind !== 'story' && trim((string) $post->linkedin_text) !== '';
            }
            if ($a->platform === SocialAccount::THREADS) {
                // Threads gets a post only as its own short text.
                return trim((string) $post->threads_text) !== '';
            }

            return true;
        });
        $keep = [];
        foreach ($accounts as $account) {
            $target = SocialPostTarget::query()->firstOrCreate(
                ['social_post_id' => $post->id, 'social_account_id' => $account->id],
                ['status' => SocialPostTarget::PENDING],
            );
            $keep[] = $target->id;
        }
        SocialPostTarget::query()->where('social_post_id', $post->id)->whereNotIn('id', $keep)
            ->whereIn('status', [SocialPostTarget::PENDING, SocialPostTarget::FAILED])->delete();
    }

    /** A channel was connected, added or switched: the posts still to go get its row (or lose it). */
    public function syncUpcoming(): int
    {
        $posts = SocialPost::query()->whereIn('status', [SocialPost::DRAFT, SocialPost::APPROVED])
            ->where('publish_at', '>=', now()->subDay())->get();
        foreach ($posts as $post) {
            $this->syncTargets($post);
        }

        return $posts->count();
    }

    public function approve(SocialPost $post, int $userId): void
    {
        if (! in_array($post->status, [SocialPost::DRAFT, SocialPost::EXPIRED], true)) {
            return;
        }
        $publishAt = $post->publish_at;
        if ($post->status === SocialPost::EXPIRED || $publishAt->isPast()) {
            $publishAt = now()->addMinutes(10);
        }
        $post->update(['status' => SocialPost::APPROVED, 'approved_by' => $userId, 'approved_at' => now(), 'publish_at' => $publishAt]);
        // Paylaşım düzeni: an approved post joins the end of the line unless its date is fixed.
        if (! $post->pinned) {
            app(SocialSchedule::class)->enqueue($post);
        }
    }

    /** Tarihi sabitle / sıraya al: a fixed post keeps its own day and hour; a freed one joins the end of the line. */
    public function pin(SocialPost $post, bool $pinned): void
    {
        if (! $post->isEditable()) {
            return;
        }
        $post->update(['pinned' => $pinned]);
        if ($post->status === SocialPost::APPROVED) {
            $pinned ? app(SocialSchedule::class)->reflow() : app(SocialSchedule::class)->enqueue($post);
        }
    }

    /** Instagram görünümü › "Onayla ve şimdi yayınla": the publisher takes it in its next run (a few minutes). */
    public function publishNow(SocialPost $post, int $userId): void
    {
        if (in_array($post->status, [SocialPost::DRAFT, SocialPost::EXPIRED], true)) {
            $this->approve($post, $userId);
        }
        if ($post->status === SocialPost::APPROVED) {
            // Out of the line: it goes now and the others close the gap.
            $post->update(['publish_at' => now(), 'pinned' => true]);
            app(SocialSchedule::class)->reflow();
        } elseif (in_array($post->status, [SocialPost::FAILED, SocialPost::PARTIAL], true)) {
            $this->retry($post);
        }
    }

    /**
     * Instagram görünümü › Sil on a published post: deleted on Facebook (the Graph API allows it); Instagram's API
     * cannot delete a post, so there it is deleted in the app and the post only leaves our grid.
     *
     * @return list<string> what could not be deleted at the source
     */
    public function takeDown(SocialPost $post): array
    {
        $left = [];
        foreach ($post->targets()->with('account')->get() as $target) {
            if ($target->status !== SocialPostTarget::PUBLISHED || $target->external_id === null) {
                continue;
            }
            if ($target->account?->platform === SocialAccount::FACEBOOK) {
                try {
                    app(SocialGraph::class)->delete($target->external_id, (string) $target->account->access_token);
                    $target->update(['status' => SocialPostTarget::SKIPPED, 'error' => 'Facebook\'tan silindi.']);
                } catch (Throwable $e) {
                    $left[] = 'Facebook ('.$e->getMessage().')';
                }
            } elseif ($target->account?->platform === SocialAccount::INSTAGRAM) {
                $left[] = 'Instagram';
            }
        }
        $post->update(['removed_at' => now()]);

        return $left;
    }

    /** Back to draft (only while nothing went out). */
    public function unapprove(SocialPost $post): void
    {
        if ($post->status === SocialPost::APPROVED && ! $post->targets()->whereIn('status', [SocialPostTarget::PUBLISHED, SocialPostTarget::PROCESSING, SocialPostTarget::DONE])->exists()) {
            $post->update(['status' => SocialPost::DRAFT, 'approved_by' => null, 'approved_at' => null]);
            app(SocialSchedule::class)->reflow();
        }
    }

    public function skip(SocialPost $post): void
    {
        if ($post->isEditable()) {
            $post->update(['status' => SocialPost::SKIPPED]);
            $post->targets()->whereIn('status', [SocialPostTarget::PENDING, SocialPostTarget::FAILED])->update(['status' => SocialPostTarget::SKIPPED]);
            app(SocialSchedule::class)->reflow();
        }
    }

    public function retry(SocialPost $post): void
    {
        $post->targets()->where('status', SocialPostTarget::FAILED)->update(['status' => SocialPostTarget::PENDING, 'attempts' => 0, 'error' => null, 'container_id' => null]);
        if (in_array($post->status, [SocialPost::FAILED, SocialPost::PARTIAL], true)) {
            $post->update(['status' => SocialPost::APPROVED, 'publish_at' => $post->publish_at->isPast() ? now() : $post->publish_at]);
        }
    }

    /** @param  array{caption?: ?string, linkedin_text?: ?string, threads_text?: ?string, personal_text?: ?string, publish_at?: ?string, title?: ?string, ai_label?: ?bool}  $data */
    public function edit(SocialPost $post, array $data): void
    {
        if (! $post->isEditable()) {
            throw new InvalidArgumentException('Yayınlanmış gönderi değiştirilemez.');
        }
        $update = [];
        if (array_key_exists('caption', $data)) {
            $update['caption'] = $this->clean($data['caption'], 2200);
        }
        if (array_key_exists('linkedin_text', $data)) {
            $update['linkedin_text'] = $this->clean($data['linkedin_text'], 3000);
        }
        if (array_key_exists('threads_text', $data)) {
            $update['threads_text'] = $this->clean($data['threads_text'], 1000);
        }
        if (array_key_exists('personal_text', $data)) {
            $update['personal_text'] = $this->clean($data['personal_text'], 3000);
        }
        if (array_key_exists('title', $data)) {
            $update['title'] = $data['title'] !== null ? Str::limit(trim($data['title']), 190, '') : null;
        }
        if (isset($data['ai_label'])) {
            $update['ai_label'] = $this->aiLabel((string) $post->kind, $data['ai_label']);
        }
        $moved = false;
        if (filled($data['publish_at'] ?? null)) {
            $at = Carbon::parse((string) $data['publish_at'], self::TIMEZONE)->utc();
            // A time typed by hand is a fixed date: the line no longer moves this post.
            if ($at->format('Y-m-d H:i') !== $post->publish_at->utc()->format('Y-m-d H:i')) {
                $update['publish_at'] = $at;
                $update['pinned'] = true;
                $moved = true;
            }
        }
        $post->update($update);
        if ($moved && $post->status === SocialPost::APPROVED) {
            app(SocialSchedule::class)->reflow();
        }
        $this->syncTargets($post->fresh());
    }

    public function markManualDone(SocialPostTarget $target): void
    {
        if (in_array($target->status, [SocialPostTarget::MANUAL, SocialPostTarget::PENDING], true)) {
            $target->update(['status' => SocialPostTarget::DONE, 'published_at' => now()]);
            app(SocialPublisher::class)->settle($target->post()->with('targets')->firstOrFail());
        }
    }

    public function delete(SocialPost $post): void
    {
        if (! in_array($post->status, [SocialPost::DRAFT, SocialPost::SKIPPED, SocialPost::EXPIRED], true)) {
            throw new InvalidArgumentException('Yalnız taslak, atlanan ya da onaylanmamış gönderi silinir.');
        }
        foreach ($post->mediaItems() as $item) {
            Storage::disk('public')->delete($item['path']);
        }
        $post->delete();
    }

    /** @return array{path: string, type: string, width?: int, height?: int} */
    private function storeFile(SocialPost $post, int $index, string $bytes, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $head = substr($bytes, 0, 16);
        $isVideo = in_array($ext, ['mp4', 'mov'], true) || str_contains($head, 'ftyp');
        $dir = 'social/'.$post->id;
        if ($isVideo) {
            if (strlen($bytes) > self::MAX_VIDEO_BYTES) {
                throw new InvalidArgumentException('Video 100 MB\'tan büyük.');
            }
            $path = $dir.'/'.($index + 1).'-'.Str::random(6).'.mp4';
            Storage::disk('public')->put($path, $bytes);

            return ['path' => $path, 'type' => 'video'];
        }
        if (strlen($bytes) > self::MAX_IMAGE_BYTES * 3) {
            throw new InvalidArgumentException('Görsel çok büyük.');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidArgumentException('Dosya '.($index + 1).' görsel ya da mp4 değil.');
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);
        $path = $dir.'/'.($index + 1).'-'.Str::random(6).'.jpg';
        Storage::disk('public')->put($path, $jpeg);

        return ['path' => $path, 'type' => 'image', 'width' => $w, 'height' => $h];
    }

    /** The label exists only for feed posts and Reels: asking for it elsewhere is refused, never dropped in silence. */
    private function aiLabel(string $kind, mixed $wanted): bool
    {
        $wanted = filter_var($wanted, FILTER_VALIDATE_BOOL);
        if ($wanted && ! in_array($kind, SocialPost::AI_LABEL_KINDS, true)) {
            throw new InvalidArgumentException('Yapay zekâ etiketi yalnız gönderi, kaydırmalı gönderi ve Reels için konur.');
        }

        return $wanted;
    }

    private function clean(?string $text, int $max): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = trim(str_replace("\r\n", "\n", $text));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
