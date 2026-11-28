<?php

namespace App\Services\AiTasks;

use App\Models\AiTask;
use App\Services\Site\TopicFit;
use App\Support\Ai\AiRouteKeys;

/**
 * Whether an answer belongs to its task, checked by rule before it is stored (every worker, MCP or API): a brief or
 * an article that is about another subject than the task's title is refused, and a brief that says it read Google
 * must show the results it read. A refused answer stays with the worker to fix; nothing wrong reaches an idea.
 */
final class AnswerFit
{
    /** Results a brief that says "searched" must list. */
    public const int MIN_RESULTS = 3;

    /** @return list<string> why the answer is refused (empty = fine) */
    public static function errors(AiTask $task, mixed $output): array
    {
        if (! is_array($output)) {
            return [];
        }
        $data = TaskRef::input($task);

        return match ((string) $task->operation) {
            AiRouteKeys::CONTENT_BRIEF => self::brief($data, $output),
            AiRouteKeys::SITE_WRITE_ARTICLE => self::article($data, $output),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $output
     * @return list<string>
     */
    private static function brief(array $data, array $output): array
    {
        $errors = [];
        $subject = trim((string) ($data['title'] ?? '').' '.(string) ($data['focus_query'] ?? ''));
        $text = implode(' ', array_map(fn (mixed $part): string => is_array($part) ? implode(' ', array_filter($part, 'is_string')) : (string) $part,
            [$output['intent'] ?? '', $output['outline'] ?? [], $output['must_cover'] ?? [], $output['gaps'] ?? [], $output['people_also_ask'] ?? []]));
        if ($subject !== '' && ! TopicFit::fits($subject, $text)) {
            $errors[] = 'Bu özet görevin konusunu anlatmıyor (görev: «'.mb_substr($subject, 0, 100).'»). Başka bir görevin cevabı gönderilmiş olabilir; bu görevin girdisini okuyup özeti yeniden yazın.';
        }
        if (($output['searched'] ?? false) === true) {
            $hosts = [];
            foreach ((array) ($output['top_results'] ?? []) as $result) {
                $host = is_array($result) ? parse_url((string) ($result['url'] ?? ''), PHP_URL_HOST) : null;
                if (is_string($host) && $host !== '') {
                    $hosts[strtolower($host)] = true;
                }
            }
            if (count($hosts) < self::MIN_RESULTS) {
                $errors[] = '`searched` true ama `top_results` en az '.self::MIN_RESULTS.' farklı sitenin adresini taşımıyor. Aramayı gerçekten yapıp okuduğunuz sonuçları adresleriyle yazın; arayamıyorsanız `searched` false olsun.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $output
     * @return list<string>
     */
    private static function article(array $data, array $output): array
    {
        if (is_array($data['translate_from'] ?? null)) {
            return [];
        }
        $subject = trim((string) data_get($data, 'plan.title', '').' '.(string) data_get($data, 'plan.focus_query', ''));
        $text = (string) ($output['title'] ?? '').' '.mb_substr(strip_tags(str_replace('<', ' <', (string) ($output['html'] ?? ''))), 0, 8000);
        if ($subject === '' || TopicFit::fits($subject, $text)) {
            return [];
        }

        return ['Bu yazı görevin konusunu anlatmıyor (görev: «'.mb_substr($subject, 0, 100).'»). Başka bir görevin yazısı gönderilmiş olabilir; bu görevin girdisini okuyup yazıyı yeniden yazın.'];
    }
}
