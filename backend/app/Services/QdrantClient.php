<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class QdrantClient
{
    private string $url;
    private string $collection;

    public function __construct()
    {
        $this->url = rtrim(env('QDRANT_URL', 'http://qdrant:6333'), '/');
        $this->collection = env('QDRANT_COLLECTION', 'docs');
    }

    public function ensureCollection(int $dim): void
    {
        Http::put("$this->url/collections/{$this->collection}", [
            'vectors' => ['size' => $dim, 'distance' => 'Cosine']
        ]);
    }

    public function upsert(string $id, array $vector, array $payload): void
    {
        Http::post("$this->url/collections/{$this->collection}/points", [
            'points' => [[ 'id' => $id, 'vector' => $vector, 'payload' => $payload ]]
        ]);
    }

    public function search(array $vector, int $k = 5): array
    {
        $res = Http::post("$this->url/collections/{$this->collection}/points/search", [
            'vector' => $vector, 'limit' => $k
        ])->json();
        return $res['result'] ?? [];
    }
}
