<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LlmClient
{
    /** База для локального Ollama (llm-контейнер) */
    private string $ollamaBaseUrl;

    /** Дефолтна локальна модель (Ollama) */
    private string $defaultLocalModel;

    /** OpenAI API key (для GPT) */
    private ?string $openAiApiKey;

    /** База для OpenAI API */
    private string $openAiBaseUrl;

    public function __construct()
    {
        // Ollama (локальний llm-контейнер)
        $this->ollamaBaseUrl = rtrim(
            (string) config('services.llm.base_url', env('LLM_BASE_URL', 'http://llm:11434')),
            '/'
        );

        $this->defaultLocalModel = (string) config('services.llm.model', env('LLM_MODEL', 'qwen2.5:3b'));

        // OpenAI
        $this->openAiApiKey  = config('services.openai.api_key', env('OPENAI_API_KEY'));
        $this->openAiBaseUrl = rtrim(
            (string) config('services.openai.base_url', env('OPENAI_BASE_URL', 'https://api.openai.com/v1')),
            '/'
        );
    }

    /**
     * Головний метод: стрім відповіді як Generator.
     * Якщо model починається з "gpt-" → йдемо в OpenAI.
     * Інакше → працюємо з локальним Ollama.
     */
    public function chatStream(array $messages, ?string $model = null): Generator
    {
        $model = $model ?: $this->defaultLocalModel;

        if (\str_starts_with($model, 'gpt-')) {
            // GPT через OpenAI
            yield from $this->chatStreamOpenAi($messages, $model);
        } else {
            // Локальна модель через Ollama
            yield from $this->chatStreamOllama($messages, $model);
        }
    }

    /**
     * Стрім з Ollama (/api/generate) — твоя поточна логіка, тільки винесена в окремий метод.
     */
    private function chatStreamOllama(array $messages, string $model): Generator
    {
        $prompt = $this->convertMessagesToPrompt($messages);

        try {
            $response = Http::timeout(120)
                ->withOptions(['stream' => true])
                ->post("{$this->ollamaBaseUrl}/api/generate", [
                    'model'  => $model,
                    'prompt' => $prompt,
                    'stream' => true,
                ]);
        } catch (\Throwable $e) {
            Log::error('LLM (Ollama) HTTP exception', [
                'message' => $e->getMessage(),
            ]);

            yield "LLM connection error: " . $e->getMessage();
            return;
        }

        if (! $response->ok()) {
            Log::error('LLM (Ollama) returned non-OK status', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            yield "LLM error: HTTP " . $response->status();
            return;
        }

        try {
            $stream = $response->toPsrResponse()->getBody();
        } catch (\Throwable $e) {
            Log::error('LLM (Ollama) stream error', [
                'message' => $e->getMessage(),
            ]);

            yield "LLM stream error: " . $e->getMessage();
            return;
        }

        $buffer = '';

        while (! $stream->eof()) {
            $buffer .= $stream->read(1024);

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line   = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if ($line === '') {
                    continue;
                }

                $data = json_decode($line, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    continue;
                }

                if (isset($data['response'])) {
                    yield $data['response'];
                }

                if (! empty($data['done'])) {
                    return;
                }
            }
        }
    }

    /**
     * Стрім з OpenAI Chat Completions (/chat/completions, stream=true).
     */
    private function chatStreamOpenAi(array $messages, string $model): Generator
    {
        if (empty($this->openAiApiKey)) {
            Log::warning('OpenAI API key is not configured');

            yield 'OpenAI API key is not configured.';
            return;
        }

        // Конвертуємо твої messages у формат OpenAI
        $openAiMessages = array_map(static function ($msg) {
            return [
                'role'    => $msg['role'] ?? 'user',
                'content' => $msg['content'] ?? '',
            ];
        }, $messages);

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->openAiApiKey,
                'Content-Type'  => 'application/json',
            ])
                ->timeout(120)
                ->withOptions(['stream' => true])
                ->post("{$this->openAiBaseUrl}/chat/completions", [
                    'model'    => $model,          // наприклад, gpt-4.1-mini
                    'messages' => $openAiMessages,
                    'stream'   => true,
                ]);
        } catch (\Throwable $e) {
            Log::error('OpenAI HTTP exception', [
                'message' => $e->getMessage(),
            ]);

            yield 'OpenAI connection error: ' . $e->getMessage();
            return;
        }

        if (! $response->ok()) {
            Log::error('OpenAI returned non-OK status', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            yield 'OpenAI error: HTTP ' . $response->status();
            return;
        }

        try {
            $stream = $response->toPsrResponse()->getBody();
        } catch (\Throwable $e) {
            Log::error('OpenAI stream error', [
                'message' => $e->getMessage(),
            ]);

            yield 'OpenAI stream error: ' . $e->getMessage();
            return;
        }

        $buffer = '';

        while (! $stream->eof()) {
            $buffer .= $stream->read(1024);

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line   = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if ($line === '' || $line === 'data: [DONE]') {
                    continue;
                }

                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $json = trim(substr($line, strlen('data:')));
                $data = json_decode($json, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    continue;
                }

                // OpenAI: choices[0].delta.content — маленькі частинки тексту
                $delta = $data['choices'][0]['delta']['content'] ?? null;

                if ($delta !== null && $delta !== '') {
                    yield $delta;
                }
            }
        }
    }

    /**
     * Конвертація ChatGPT-подібних messages → простий prompt для моделей Ollama.
     */
    private function convertMessagesToPrompt(array $messages): string
    {
        $out = '';

        foreach ($messages as $msg) {
            $role    = $msg['role'] ?? 'user';
            $content = $msg['content'] ?? '';

            if ($role === 'user') {
                $out .= "User: {$content}\n";
            } elseif ($role === 'assistant') {
                $out .= "Assistant: {$content}\n";
            }
        }

        return $out . "Assistant:";
    }
}
