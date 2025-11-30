<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Services\LlmClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

Route::post('/ai/chat', function (Request $request, LlmClient $llm) {
    $messages = $request->input('messages', []);
    $model    = $request->input('model'); // ось тут ми читаємо яку модель вибрав користувач

    return response()->stream(function () use ($llm, $messages, $model) {
        foreach ($llm->chatStream($messages, $model) as $chunk) {
            echo "data: " . $chunk . "\n\n";
            @ob_flush(); @flush();
        }
    }, 200, [
        'Content-Type'      => 'text/event-stream',
        'Cache-Control'     => 'no-cache',
        'X-Accel-Buffering' => 'no',
    ]);
});

Route::post('/ai/speak', function (Request $request) {
    $text = (string) $request->input('text', '');

    if (trim($text) === '') {
        return response()->json(['error' => 'No text provided'], 400);
    }

    try {
        Log::info('TTS request started', ['text' => $text]);

        // Звертаємось до Coqui TTS всередині docker-мережі
        $response = Http::timeout(60)->get('http://tts:5002/api/tts', [
            'text' => $text,
        ]);

        if (! $response->ok()) {
            Log::error('TTS server returned non-OK', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return response()->json([
                'error'  => 'TTS server error',
                'status' => $response->status(),
                'body'   => $response->body(),
            ], 500);
        }

        $audio = $response->body();

        return response($audio, 200, [
            'Content-Type'        => 'audio/wav',
            'Content-Disposition' => 'inline; filename="speech.wav"',
        ]);
    } catch (\Throwable $e) {
        Log::error('TTS request failed', [
            'message' => $e->getMessage(),
        ]);

        return response()->json([
            'error'   => 'TTS request failed',
            'message' => $e->getMessage(),
        ], 500);
    }
});
