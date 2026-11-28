<?php

namespace App\Services\Site;

use App\Models\Brand;
use App\Services\Brain\Playbooks;
use App\Services\Site\Backlinks\LinkDesk;
use Illuminate\Support\Facades\Cache;

/**
 * The agency's books the writer reads before an article (yakup, 2026-11-28: "SEO ve sektör kitapları yazara verilir"):
 * the SEO and AEO master books and the brand's sector book, with the lessons added to them. Only their text; a book
 * the operator edits in Ayarlar › Kitaplar reaches the next article.
 */
final class WriterBooks
{
    /** @return list<string> */
    public static function for(Brand $brand): array
    {
        $keys = ['seo', 'aeo', LinkDesk::isHealth($brand) ? 'sektor-saglik' : 'sektor-yerel-hizmet'];

        return Cache::remember('writer-books:'.implode(',', $keys), 300, function () use ($keys): array {
            $books = app(Playbooks::class);

            return array_values(array_filter(array_map(fn (string $key): ?string => ($book = $books->get($key)) !== null ? mb_substr($books->text($book), 0, Playbooks::MAX_BODY) : null, $keys)));
        });
    }
}
