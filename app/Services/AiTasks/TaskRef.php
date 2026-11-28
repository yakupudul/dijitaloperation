<?php

namespace App\Services\AiTasks;

use App\Models\AiTask;
use App\Support\Ai\AiRouteKeys;

/**
 * Cevap kimliği (yakup, 2026-11-28: briefs and articles landed on other ideas). A worker that answers several tasks
 * in one round could send the answer of one task under the id of another. Every served task now carries `task_ref`
 * (its id and subject); the answer must repeat it inside its own object, written with the content, so an answer sent
 * under another task's id is refused instead of stored. Writing work is served in small packs for the same reason.
 */
final class TaskRef
{
    public const string FIELD = 'task_ref';

    /** Operations whose answer must carry its task_ref. */
    public const array REQUIRED = [AiRouteKeys::SITE_WRITE_ARTICLE, AiRouteKeys::CONTENT_BRIEF, AiRouteKeys::CONTENT_REVIEW];

    /** Tasks one get-tasks call serves at most for these operations (one article per request). */
    public const array PACK = [AiRouteKeys::SITE_WRITE_ARTICLE => 1, AiRouteKeys::CONTENT_BRIEF => 5, AiRouteKeys::CONTENT_REVIEW => 5];

    public static function required(string $operation): bool
    {
        return in_array($operation, self::REQUIRED, true);
    }

    /** "60244 · Saç ekimi ameliyatı ne kadar sürer?" */
    public static function for(AiTask $task): string
    {
        $title = self::title($task);

        return $task->id.($title !== '' ? ' · '.mb_substr($title, 0, 80) : '');
    }

    /** The subject the task's input names (the idea title, the translated article, the checked text). */
    public static function title(AiTask $task): string
    {
        $data = self::input($task);

        return trim((string) (data_get($data, 'plan.title') ?? data_get($data, 'translate_from.title') ?? data_get($data, 'title') ?? data_get($data, 'items.0.title') ?? ''));
    }

    /** @return array<string, mixed> the DATA_JSON pack of the task */
    public static function input(AiTask $task): array
    {
        $input = (string) $task->input;
        $start = strpos($input, "\n");
        $data = json_decode($start === false ? $input : substr($input, $start + 1), true);

        return is_array($data) ? $data : [];
    }

    /**
     * The task's schema as the worker gets it: the answer names its task.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function schema(array $schema, string $operation): array
    {
        if (! self::required($operation) || ! is_array($schema['properties'] ?? null)) {
            return $schema;
        }
        $schema['properties'][self::FIELD] = ['type' => 'string', 'description' => 'Copy this task\'s own `task_ref` here, unchanged. An answer without it, or with another task\'s, is refused.'];
        $schema['required'] = array_values(array_unique([...(array) ($schema['required'] ?? []), self::FIELD]));

        return $schema;
    }

    /**
     * Takes the task_ref out of the answer and checks it names this task.
     *
     * @return array{0: mixed, 1: ?string} the answer without its task_ref, and why it is refused (null = fine)
     */
    public static function take(AiTask $task, mixed $output): array
    {
        $ref = null;
        if (is_array($output) && array_key_exists(self::FIELD, $output)) {
            $ref = trim((string) (is_scalar($output[self::FIELD]) ? $output[self::FIELD] : ''));
            unset($output[self::FIELD]);
        }
        if ($ref === null || $ref === '') {
            return [$output, self::required((string) $task->operation)
                ? 'Cevapta `task_ref` yok. Bu işte her cevap kendi görevinin task_ref değerini taşır ('.self::for($task).'); cevabı o görevin girdisine bakarak yazıp task_ref ile yeniden gönderin.'
                : null];
        }
        if (preg_match('/^\D*(\d+)/', $ref, $m) !== 1 || (int) $m[1] !== (int) $task->id) {
            return [$output, 'Bu cevap başka bir görev için yazılmış (task_ref: '.mb_substr($ref, 0, 60).'), ama '.$task->id.' numaralı göreve gönderildi ('.self::for($task)
                .'). Cevapları kendi görevleriyle eşleştirip yeniden gönderin.'];
        }

        return [$output, null];
    }
}
