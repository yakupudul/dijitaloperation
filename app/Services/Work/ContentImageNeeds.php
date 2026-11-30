<?php

namespace App\Services\Work;

use App\Models\Brand;
use App\Models\Reminder;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\Calendar\QuickCapture;
use App\Services\Site\BrandCover;
use App\Services\Site\SiteSuggestionTypes;

/**
 * Eksik fotoğraf (yakup, 2026-11-30: "uygun görsel bulunmazsa benden iste, ben yükleyeyim, sen siteye yükle"). An
 * article never waits for a photo and never takes an unrelated one: it goes out without an image. Once a week the
 * subjects that went out that way are gathered per brand into ONE job in Yapılacaklar. The photos are asked for per
 * subject, not per article: a photo named after its subject in the site's media library is picked for every later
 * article of that subject too.
 */
final class ContentImageNeeds
{
    /** Articles sent within this many days are looked at. */
    public const int DAYS = 30;

    /** Subjects named in one job. */
    public const int MAX_SUBJECTS = 8;

    public function __construct(private readonly QuickCapture $capture) {}

    /** @return array{brands: int, asked: int} */
    public function ask(?User $operator): array
    {
        $out = ['brands' => 0, 'asked' => 0];
        if ($operator === null) {
            return $out;
        }
        $ideas = Suggestion::query()->where('channel', 'search')->where('action_type', SiteSuggestionTypes::CONTENT)
            ->whereNotNull('action->article_write_id')->where('updated_at', '>=', now()->subDays(self::DAYS))
            ->with(['cluster.service'])->orderBy('id')->get(['id', 'brand_id', 'cluster_id', 'title', 'action'])
            ->filter(fn (Suggestion $s): bool => ($s->action['kind'] ?? 'new') !== 'update' && array_key_exists('image', (array) $s->action) && $s->action['image'] === null
                && empty($s->action['image_asked']));
        foreach ($ideas->groupBy('brand_id') as $brandId => $rows) {
            $brand = Brand::query()->find($brandId);
            if ($brand === null || BrandCover::styleOf($brand) !== null) {
                continue;
            }
            $out['brands']++;
            $subjects = $rows->map(fn (Suggestion $s): string => trim((string) ($s->cluster?->service?->name ?? $s->cluster?->name ?? $s->title)))
                ->filter()->unique(fn (string $name): string => mb_strtolower($name))->take(self::MAX_SUBJECTS)->values();
            if ($subjects->isEmpty()) {
                continue;
            }
            $title = $brand->name.' yazıları için fotoğraf yükle';
            $open = Reminder::query()->where('user_id', $operator->id)->where('kind', 'task')->whereNull('done_at')->where('title', $title)->exists();
            if (! $open) {
                $row = $this->capture->capture($operator, $title."\n".'Şu konularda sitede uygun fotoğraf yok, '.$rows->count().' yazı görselsiz yayında: '.$subjects->implode(', ').'. '
                    .'Markanın kendi fotoğraflarını proje sohbetine yükle, dosya adında konu yazsın. Claude siteye yükler, bu yazılara koyar; aynı konudaki sonraki yazılar da o fotoğrafı kullanır.');
                if ((int) $row->brand_id !== (int) $brand->id) {
                    $row->forceFill(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id])->save();
                }
                $out['asked']++;
            }
            // Asked once: the same article does not bring the job back after it is ticked.
            $rows->each(fn (Suggestion $s) => $s->forceFill(['action' => array_merge((array) $s->action, ['image_asked' => now()->toDateString()])])->saveQuietly());
        }

        return $out;
    }
}
