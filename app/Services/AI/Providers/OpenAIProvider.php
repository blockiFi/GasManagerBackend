<?php

namespace App\Services\AI\Providers;

use App\Services\AI\Contracts\AIProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAIProvider implements AIProvider
{
    public function isConfigured(): bool
    {
        return filled(config('services.openai.key'));
    }

    public function complete(string $model, string $prompt, ?string $imagePath = null, int $maxTokens = 1024): string
    {
        $content = [['type' => 'text', 'text' => $prompt]];
        if ($imagePath !== null) {
            $image = base64_encode(file_get_contents($imagePath));
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,'.$image]];
        }

        $response = Http::withToken(config('services.openai.key'))
            ->timeout(120)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => $content],
                ],
                'max_tokens' => $maxTokens,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI request failed: '.($response->json('error.message') ?? $response->status()));
        }

        $text = $response->json('choices.0.message.content');
        if (! is_string($text)) {
            throw new RuntimeException('OpenAI returned no text.');
        }

        return $text;
    }
}
