<?php

namespace App\Http\Controllers;

use App\Services\LlmClient;
use Illuminate\Http\Request;

class AiChatController extends Controller
{
    public function chat(Request $req, LlmClient $llm)
    {
        $messages = $req->input('messages', []);
        return response()->stream(function() use ($llm, $messages) {
            echo "event: open\n\n"; @ob_flush(); @flush();
            foreach ($llm->chatStream($messages) as $chunk) {
                echo "data: " . $chunk . "\n\n";
                @ob_flush(); @flush();
            }
            echo "event: end\n\n"; @ob_flush(); @flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no', // для Nginx
        ]);
    }
}
