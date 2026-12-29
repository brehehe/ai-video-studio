<?php

namespace App\Services\Kriukarta;

use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaClient
{
    public function baseUrl(): string
    {
        return rtrim((string) config('kriukarta.ollama.url'), '/');
    }

    public function model(): string
    {
        return (string) config('kriukarta.ollama.model');
    }

    /** @return array{ok:bool,models:array<int,array{name:string,size:int}>,model_present:bool,error?:string,latency_ms:int} */
    public function health(): array
    {
        $start = microtime(true);
        try {
            $res = Http::timeout(4)->acceptJson()->get($this->baseUrl().'/api/tags');
            $latency = (int) round((microtime(true) - $start) * 1000);
            if (! $res->successful()) {
                return ['ok' => false, 'models' => [], 'model_present' => false, 'error' => 'OLLAMA_HTTP_'.$res->status(), 'latency_ms' => $latency];
            }
            $models = [];
            foreach ((array) ($res->json('models') ?? []) as $m) {
                if (isset($m['name'])) {
                    $models[] = ['name' => (string) $m['name'], 'size' => (int) ($m['size'] ?? 0)];
                }
            }
            $present = false;
            foreach ($models as $m) {
                if ($m['name'] === $this->model() || str_starts_with($m['name'], $this->model().':')) {
                    $present = true;
                }
            }

            return ['ok' => true, 'models' => $models, 'model_present' => $present, 'latency_ms' => $latency];
        } catch (Throwable) {
            return ['ok' => false, 'models' => [], 'model_present' => false, 'error' => 'OLLAMA_UNREACHABLE', 'latency_ms' => (int) round((microtime(true) - $start) * 1000)];
        }
    }

    public function chat(array $messages, array $schema, array $options = []): array
    {
        $model = $this->model();
        if (! preg_match('/^qwen[\w.-]*:[\w.-]+$/', $model) || str_contains($model, 'cloud')) {
            throw new PlannerException('OLLAMA_MODEL_INVALID', 'Model harus model lokal Qwen.');
        }
        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => $schema,
            'keep_alive' => 0,
            'options' => array_merge([
                'temperature' => 0.12,
                'num_ctx' => (int) config('kriukarta.ollama.num_ctx', 8192),
                'num_predict' => (int) config('kriukarta.ollama.num_predict', 1800),
                'num_thread' => (int) config('kriukarta.ollama.num_thread', 3),
                'num_gpu' => 0,
            ], $options),
            'messages' => $messages,
        ];
        $start = microtime(true);
        try {
            $res = Http::timeout((int) config('kriukarta.ollama.timeout', 240))
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl().'/api/chat', $payload);
        } catch (Throwable $e) {
            $message = str_contains($e->getMessage(), 'cURL error 28') ? 'OLLAMA_TIMEOUT' : 'OLLAMA_UNREACHABLE';
            throw new PlannerException($message);
        }
        if (! $res->successful()) {
            throw new PlannerException('OLLAMA_HTTP_'.$res->status());
        }
        $body = $res->body();
        if (strlen($body) > 4_000_000) {
            throw new PlannerException('OLLAMA_RESPONSE_TOO_LARGE');
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new PlannerException('OLLAMA_DATA');
        }
        $content = (string) ($json['message']['content'] ?? '');
        $content = preg_replace('/<think>.*?<\/think>/s', '', $content) ?? $content;
        $content = trim($content);
        if ($content === '') {
            throw new PlannerException('OLLAMA_EMPTY');
        }
        if (! str_starts_with($content, '{') && preg_match('/\{.*\}/s', $content, $m)) {
            $content = $m[0];
        }

        return [
            'content' => $content,
            'model' => (string) ($json['model'] ?? $model),
            'total_duration_ms' => (int) round(((int) ($json['total_duration'] ?? 0)) / 1_000_000),
            'wall_ms' => (int) round((microtime(true) - $start) * 1000),
            'usage' => [
                'prompt_eval_count' => $json['prompt_eval_count'] ?? null,
                'eval_count' => $json['eval_count'] ?? null,
                'done_reason' => $json['done_reason'] ?? null,
            ],
        ];
    }
}
