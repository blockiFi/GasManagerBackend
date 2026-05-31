<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaystackService
{
    private string $secret;

    private string $webhookSecret;

    public function __construct()
    {
        $this->secret = (string) config('services.paystack.secret', '');
        $this->webhookSecret = (string) config('services.paystack.webhook_secret', '');
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{authorization_url: string, reference: string, access_code?: string}
     */
    public function initialize(string $email, int $amountKobo, string $reference, array $metadata = []): array
    {
        $this->assertConfigured();

        $callbackUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/').'/dashboard/subscribe';

        $response = Http::withToken($this->secret)
            ->acceptJson()
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $email,
                'amount' => $amountKobo,
                'reference' => $reference,
                'currency' => 'NGN',
                'callback_url' => $callbackUrl,
                'metadata' => $metadata,
            ]);

        if (! $response->successful() || ! ($response->json('status') === true)) {
            throw new RuntimeException($response->json('message') ?? 'Paystack initialization failed.');
        }

        $data = $response->json('data') ?? [];

        return [
            'authorization_url' => (string) ($data['authorization_url'] ?? ''),
            'reference' => (string) ($data['reference'] ?? $reference),
            'access_code' => $data['access_code'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $reference): array
    {
        $this->assertConfigured();

        $response = Http::withToken($this->secret)
            ->acceptJson()
            ->get('https://api.paystack.co/transaction/verify/'.urlencode($reference));

        if (! $response->successful()) {
            throw new RuntimeException($response->json('message') ?? 'Paystack verification failed.');
        }

        return $response->json() ?? [];
    }

    public function verifyWebhookSignature(string $payload, ?string $signature): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        $computed = hash_hmac('sha512', $payload, $this->webhookSecret);

        return hash_equals($computed, $signature);
    }

    private function assertConfigured(): void
    {
        if ($this->secret === '') {
            throw new RuntimeException('Paystack secret key is not configured.');
        }
    }
}
