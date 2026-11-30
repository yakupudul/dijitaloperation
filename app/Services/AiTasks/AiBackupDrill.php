<?php

namespace App\Services\AiTasks;

use App\Services\Ai\AiProviderRuntimeConfig;
use App\Services\Assistant\PushNotifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Yedek tatbikatı: a backup that only stands on the list protects nothing. Once a week the first API backup answers
 * one tiny real request, and every day the list is counted; when no backup could take over, the operator is told
 * before the working provider ever misses a round.
 */
final class AiBackupDrill
{
    private const string KEY = 'ai-backup-drill';

    public function __construct(private readonly AiWorkers $workers, private readonly AiProviderRuntimeConfig $runtime) {}

    /** @return array{ok: bool, worker: ?string, message: string, at: string}|null */
    public function last(): ?array
    {
        $last = Cache::get(self::KEY);

        return is_array($last) ? $last : null;
    }

    /**
     * One real request to the first API backup that is switched on. A held backup (cap, pause, earlier error) is
     * reported with its reason without a call.
     *
     * @return array{ok: bool, worker: ?string, message: string, at: string}
     */
    public function run(): array
    {
        $active = $this->workers->active();
        $worker = collect($this->workers->order())->first(fn (string $key): bool => $key !== $active && ! AiWorkers::isMcp($key)
            && ($this->workers->settings()['api'][$key]['enabled'] ?? false));
        $result = match (true) {
            $worker === null => [false, 'Açık bir API yedeği yok.'],
            $this->workers->downReason($worker) !== null => [false, (string) $this->workers->downReason($worker)],
            default => $this->ask($worker),
        };
        $row = ['ok' => $result[0], 'worker' => $worker, 'message' => $result[1], 'at' => now()->toIso8601String()];
        Cache::forever(self::KEY, $row);
        $this->warn();

        return $row;
    }

    /** The daily count: tells the operator once in three days while nothing could take over. */
    public function warn(): void
    {
        $last = $this->last();
        $backups = $this->workers->backups();
        // A backup whose last drill failed does not count, however alive it looks on the list.
        $usable = array_filter($backups, fn (string $key): bool => $last === null || $last['ok'] || $last['worker'] !== $key);
        if ($usable !== []) {
            return;
        }
        $active = $this->workers->active();
        app(PushNotifier::class)->send('ai-no-backup', 'Çalışabilir yedek AI yok',
            ($active !== null ? AiWorkers::LABELS[$active].' bir tura gelmezse işler birikir. ' : 'Şu an çalışan sağlayıcı da yok. ')
            .($last !== null && ! $last['ok'] ? 'Son deneme: '.$last['message'] : 'Yedeklerin hiçbiri devralacak durumda değil.'),
            'warning', route('operator.settings.ai-workers'), 72);
    }

    /** @return array{0: bool, 1: string} */
    private function ask(string $worker): array
    {
        $model = (string) $this->workers->settings()['api'][$worker]['model'];
        try {
            if ($worker === AiWorkers::CLAUDE_API) {
                if (! $this->runtime->prepareAnthropic()) {
                    return [false, 'Claude API anahtarı girilmemiş.'];
                }
                $response = Http::withHeaders(['x-api-key' => (string) config('ai.providers.anthropic.key'), 'anthropic-version' => '2023-06-01'])->timeout(40)
                    ->post(rtrim((string) config('ai.providers.anthropic.url', 'https://api.anthropic.com/v1'), '/').'/messages',
                        ['model' => $model, 'max_tokens' => 8, 'messages' => [['role' => 'user', 'content' => 'Yalnız "tamam" yaz.']]]);
            } else {
                $this->runtime->prepare(['openai']);
                $response = Http::withToken((string) config('ai.providers.openai.key'))->timeout(40)
                    ->post(rtrim((string) config('ai.providers.openai.url', 'https://api.openai.com/v1'), '/').'/chat/completions',
                        ['model' => $model, 'max_completion_tokens' => 16, 'messages' => [['role' => 'user', 'content' => 'Yalnız "tamam" yaz.']]]);
            }
        } catch (Throwable $exception) {
            return [false, 'Sağlayıcıya ulaşılamadı.'];
        }
        if ($response->successful()) {
            return [true, 'Cevap verdi ('.$model.').'];
        }

        return [false, 'Cevap vermedi ('.$response->status().'): '.mb_substr(trim((string) ($response->json('error.message') ?? '')), 0, 160)];
    }
}
