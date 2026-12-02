<?php

namespace App\Services\Site;

use App\Models\DigitalAsset;
use App\Services\Integrations\WordPress\WordPressSiteBuilder;
use App\Services\SeoTasks\QuestionMarks;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Canlı soru işareti denetimi (yakup 2026-12-02, Burcu Kısa: "başlıklarında ne soru işareti"): QuestionMarks only runs
 * on articles MoxDOP writes or sends, so a post sent before the rule existed (scheduled ahead and published later) or
 * edited on the site keeps its question headings without "?". This reads the published posts and pages of every
 * serviced website over its connector and puts the mark back on the post title, the SEO title and the <h1>–<h6>
 * headings of the body. Nothing else of the text changes; each write is logged on the site and undoable.
 *
 * A post is read again only when its modified date changed since its last clean check. Builder pages (Elementor) are
 * left alone: update_content refuses them.
 */
final class LiveQuestionMarks
{
    private const string SEEN = 'live-qm:';

    /** Post types whose body is read for headings; other types (Q&A docs) get their titles checked. */
    private const array BODY_TYPES = ['post', 'page'];

    private const array EDITABLE = ['classic', 'gutenberg', 'block', ''];

    /** @var (Closure(int, string, array<string, mixed>): array<string, mixed>)|null */
    private ?Closure $call = null;

    public function __construct(private readonly WordPressSiteBuilder $builder) {}

    /** Tests: answer the site's tools without a connector. */
    public function usingTool(Closure $call): self
    {
        $this->call = $call;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(int $siteId, string $tool, array $arguments): array
    {
        return $this->call !== null ? ($this->call)($siteId, $tool, $arguments) : $this->builder->tool($siteId, $tool, $arguments);
    }

    /**
     * @return array{sites: int, checked: int, fixed: int, lines: int, errors: list<string>, posts: list<array{site: int, id: int, lines: list<string>}>}
     */
    public function sweepAll(bool $dryRun = false): array
    {
        $out = ['sites' => 0, 'checked' => 0, 'fixed' => 0, 'lines' => 0, 'errors' => [], 'posts' => []];
        $sites = DigitalAsset::query()->where('type', 'website')->whereNotNull('brand_id')->pluck('id');
        foreach ($sites as $siteId) {
            if (! BrandlessSites::serviced((int) $siteId)) {
                continue;
            }
            try {
                $one = $this->sweep((int) $siteId, $dryRun);
            } catch (Throwable $error) {
                $out['errors'][] = 'site '.$siteId.': '.$error->getMessage();

                continue;
            }
            $out['sites']++;
            $out['checked'] += $one['checked'];
            $out['fixed'] += $one['fixed'];
            $out['lines'] += $one['lines'];
            $out['errors'] = array_merge($out['errors'], $one['errors']);
            $out['posts'] = array_merge($out['posts'], $one['posts']);
        }

        return $out;
    }

    /**
     * @return array{checked: int, fixed: int, lines: int, errors: list<string>, posts: list<array{site: int, id: int, lines: list<string>}>}
     */
    public function sweep(int $siteId, bool $dryRun = false): array
    {
        $out = ['checked' => 0, 'fixed' => 0, 'lines' => 0, 'errors' => [], 'posts' => []];
        $page = 1;
        do {
            $one = $this->sweepPage($siteId, $page, $dryRun);
            foreach (['checked', 'fixed', 'lines'] as $key) {
                $out[$key] += $one[$key];
            }
            $out['errors'] = array_merge($out['errors'], $one['errors']);
            $out['posts'] = array_merge($out['posts'], $one['posts']);
            $page++;
        } while ($page <= $one['pages'] && $one['listed'] > 0);

        if (! $dryRun && $out['fixed'] > 0) {
            Log::info('live-question-marks', ['site' => $siteId, 'fixed' => $out['fixed'], 'lines' => $out['lines']]);
        }

        return $out;
    }

    /**
     * One list page (50 published posts, newest first) of the site: what the MCP site-tool "question_marks" runs, so a
     * call stays short.
     *
     * @return array{page: int, pages: int, listed: int, checked: int, fixed: int, lines: int, errors: list<string>, posts: list<array{site: int, id: int, lines: list<string>}>}
     */
    public function sweepPage(int $siteId, int $page = 1, bool $dryRun = false, bool $recheck = false): array
    {
        if (! BrandlessSites::serviced($siteId)) {
            throw new \RuntimeException(BrandlessSites::reason($siteId));
        }
        $out = ['page' => $page, 'pages' => 1, 'listed' => 0, 'checked' => 0, 'fixed' => 0, 'lines' => 0, 'errors' => [], 'posts' => []];
        $list = $this->tool($siteId, 'list_content', ['status' => 'publish', 'post_type' => 'any', 'per_page' => 50, 'page' => max(1, $page)]);
        $items = (array) ($list['items'] ?? []);
        $out['pages'] = (int) ($list['pages'] ?? 1);
        $out['listed'] = count($items);
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }
            $key = self::SEEN.$siteId.':'.(int) $item['id'];
            $stamp = (string) ($item['modified'] ?? '');
            if (! $recheck && $stamp !== '' && Cache::get($key) === $stamp) {
                continue;
            }
            $out['checked']++;
            usleep(app()->runningUnitTests() ? 0 : 250000);
            try {
                $lines = $this->checkItem($siteId, $item, $dryRun);
            } catch (Throwable $error) {
                $out['errors'][] = 'site '.$siteId.' post '.$item['id'].': '.$error->getMessage();

                continue;
            }
            if ($lines !== []) {
                $out['fixed']++;
                $out['lines'] += count($lines);
                $out['posts'][] = ['site' => $siteId, 'id' => (int) $item['id'], 'lines' => $lines];
            }
            if (! $dryRun && $stamp !== '' && $lines === []) {
                Cache::put($key, $stamp, now()->addDays(60));
            }
        }

        return $out;
    }

    /**
     * The question lines of one post that lacked "?" (and were written back unless dry run).
     *
     * @param  array<string, mixed>  $item  a list_content row
     * @return list<string>
     */
    public function checkItem(int $siteId, array $item, bool $dryRun = false): array
    {
        $id = (int) $item['id'];
        $title = (string) ($item['title'] ?? '');
        $seoTitle = (string) ($item['seo_title'] ?? '');
        $type = (string) ($item['type'] ?? '');
        $builder = strtolower((string) ($item['builder'] ?? ''));
        $readBody = in_array($type, self::BODY_TYPES, true) && in_array($builder, self::EDITABLE, true);

        if (in_array($type, self::BODY_TYPES, true) && ! $readBody) {
            return [];
        }
        $source = null;
        $language = self::language($item, $title);
        if ($readBody) {
            $post = $this->tool($siteId, 'get_content', ['id' => $id, 'max_chars' => 400000]);
            if (($post['editable'] ?? true) === false) {
                return [];
            } else {
                $source = (string) ($post['source'] ?? '');
                $language = self::language($item, $title.' '.mb_substr(strip_tags($source), 0, 400));
            }
        }

        // English headings like "How the results emerge" read as questions to the rule; the live sweep stays Turkish.
        if ($language !== 'tr') {
            return [];
        }
        $lines = [];
        $newTitle = QuestionMarks::fix($title, $language);
        if ($newTitle !== $title) {
            $lines[] = $title;
        }
        $newSeo = $seoTitle !== '' ? QuestionMarks::fix($seoTitle, $language, QuestionMarks::TITLE_MAX) : '';
        if ($newSeo !== $seoTitle) {
            $lines[] = 'SEO: '.$seoTitle;
        }
        $newSource = $source;
        if ($source !== null && $source !== '') {
            $newSource = QuestionMarks::fixHtml($source, $language);
            if ($newSource !== $source) {
                preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/isu', $source, $m);
                foreach ($m[2] as $heading) {
                    $plain = trim(html_entity_decode(strip_tags($heading), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (QuestionMarks::missing($plain, $language)) {
                        $lines[] = $plain;
                    }
                }
            }
        }
        if ($lines === [] || $dryRun) {
            return $lines;
        }

        $content = [];
        if ($newTitle !== $title) {
            $content['title'] = $newTitle;
        }
        if ($newSource !== $source && $newSource !== null) {
            $content['content'] = $newSource;
        }
        if ($content !== []) {
            $this->tool($siteId, 'update_content', ['id' => $id] + $content);
        }
        if ($newSeo !== $seoTitle) {
            $this->tool($siteId, 'update_seo', ['id' => $id, 'seo_title' => $newSeo]);
        }

        return $lines;
    }

    /** tr / en from the post's language, else from the text (Turkish letters → tr). */
    public static function language(array $item, string $text): string
    {
        $language = strtolower(substr((string) ($item['language'] ?? ''), 0, 2));
        if ($language !== '') {
            return $language;
        }

        return preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $text) === 1 ? 'tr' : 'en';
    }
}
