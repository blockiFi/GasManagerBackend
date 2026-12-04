<?php

namespace App\Services\AI\Contracts;

interface AIProvider
{
    /** True when the provider's API key is set. */
    public function isConfigured(): bool;

    /**
     * Send one prompt (optionally with one image) and return the model's text reply.
     *
     * @throws \RuntimeException when the request fails or returns no text.
     */
    public function complete(string $model, string $prompt, ?string $imagePath = null, int $maxTokens = 1024): string;
}
