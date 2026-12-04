<?php

namespace App\Services\AI\Providers;

use Anthropic\Client;
use App\Services\AI\Contracts\AIProvider;
use RuntimeException;

class AnthropicProvider implements AIProvider
{
    /** Image types the Claude API accepts. */
    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function complete(string $model, string $prompt, ?string $imagePath = null, int $maxTokens = 1024): string
    {
        if (! class_exists(Client::class)) {
            throw new RuntimeException('The Anthropic PHP SDK is not installed. Run: composer require anthropic-ai/sdk');
        }

        $content = [];
        if ($imagePath !== null) {
            $mediaType = mime_content_type($imagePath) ?: 'image/jpeg';
            if (! in_array($mediaType, self::IMAGE_TYPES, true)) {
                $mediaType = 'image/jpeg';
            }
            $content[] = [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'mediaType' => $mediaType,
                    'data' => base64_encode(file_get_contents($imagePath)),
                ],
            ];
        }
        $content[] = ['type' => 'text', 'text' => $prompt];

        $client = new Client(
            apiKey: config('services.anthropic.key'),
            baseUrl: config('services.anthropic.base_url'),
        );

        // Server-side fallback: if the chosen model declines a request, the
        // API retries it on a suitable fallback model instead of failing.
        $message = $client->beta->messages->create(
            model: $model,
            maxTokens: max($maxTokens, (int) config('ai.providers.anthropic.max_tokens', 16000)),
            messages: [
                ['role' => 'user', 'content' => $content],
            ],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined the request.');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        if ($text === '') {
            throw new RuntimeException('Claude returned no text (stop reason: '.$message->stopReason.').');
        }

        return $text;
    }
}
