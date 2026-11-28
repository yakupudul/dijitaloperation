<?php

namespace App\Livewire\Operator\Work;

use App\Services\Work\ContentOutcomes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Yazıların sonucu (yakup, 2026-11-28): what Google did with the articles that went live, per site and per article
 * type, and the articles nobody was shown (older than a month, no impression) so each can be strengthened or folded
 * into a related page. Read once an hour; nothing is written.
 */
#[Lazy]
final class ContentResultsCard extends Component
{
    #[Reactive]
    public ?int $brandId = null;

    public bool $open = false;

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function placeholder(): string
    {
        return '<div></div>';
    }

    public function render(ContentOutcomes $outcomes): View
    {
        $data = Cache::remember('content-results-card:'.($this->brandId ?? 'all'), 3600, fn (): array => $outcomes->measure($this->brandId, null, true));
        $silent = collect($data['sites'])->flatMap(fn (array $site): array => array_map(fn (array $a): array => $a + ['site' => $site['site']],
            array_filter($site['articles'] ?? [], fn (array $a): bool => ($a['outcome'] ?? null) === 'silent')))->sortByDesc('age_days')->values();

        return view('livewire.operator.work.content-results-card', ['data' => $data, 'silent' => $silent,
            'types' => ['new · blog' => 'Yeni yazı', 'update · blog' => 'Yazı güncellemesi', 'new · sss' => 'Soru sayfası', 'new · hizmet' => 'Hizmet sayfası', 'update · hizmet' => 'Hizmet sayfası güncellemesi', 'new · lokasyon' => 'Bölge sayfası']]);
    }
}
