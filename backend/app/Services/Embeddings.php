<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class Embeddings
{
    public function embed(string $text): array
    {
        // Ollama має /api/embeddings для більшості моделей (або підтяни окрему ембеддинг-модель)
        $resp = Http::post(rtrim(config('services.llm.base'), '/') . '/api/embeddings', [
            'model' => 'nomic-embed-text', // або jina/bge якщо додаси в Ollama
            'input' => $text,
        ])->json();

        return $resp['embedding'] ?? $resp['data'][0]['embedding'] ?? [];
    }
}
