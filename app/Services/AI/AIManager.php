<?php

namespace App\Services\AI;

use App\Models\AiActionSetting;
use App\Services\AI\Contracts\AIProvider;
use App\Services\AI\Providers\AnthropicProvider;
use App\Services\AI\Providers\OpenAIProvider;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Routes each AI action to the provider and model an admin picked for it,
 * falling back to the defaults in config/ai.php.
 */
class AIManager
{
    private const PROVIDERS = [
        'openai' => OpenAIProvider::class,
        'anthropic' => AnthropicProvider::class,
    ];

    /**
     * Run an AI action and return the model's text reply.
     */
    public function run(string $action, string $prompt, ?string $imagePath = null): string
    {
        $config = $this->actionConfig($action);
        ['provider' => $provider, 'model' => $model] = $this->resolve($action);

        return $this->provider($provider)->complete($model, $prompt, $imagePath, (int) ($config['max_tokens'] ?? 1024));
    }

    /**
     * The provider and model this action currently uses.
     *
     * @return array{provider: string, model: string, source: string}
     */
    public function resolve(string $action): array
    {
        $config = $this->actionConfig($action);

        try {
            $setting = AiActionSetting::query()->where('action', $action)->first();
        } catch (Throwable $e) {
            // e.g. the migration has not run yet: keep using the defaults.
            $setting = null;
        }

        if ($setting && $this->isValidModel($setting->provider, $setting->model)) {
            return ['provider' => $setting->provider, 'model' => $setting->model, 'source' => 'admin'];
        }

        if ($setting) {
            Log::warning('AI action setting points to an unknown provider/model; using default.', [
                'action' => $action,
                'provider' => $setting->provider,
                'model' => $setting->model,
            ]);
        }

        return ['provider' => $config['default_provider'], 'model' => $config['default_model'], 'source' => 'default'];
    }

    public function provider(string $name): AIProvider
    {
        $class = self::PROVIDERS[$name] ?? null;
        if (! $class) {
            throw new InvalidArgumentException("Unknown AI provider [$name].");
        }

        return app($class);
    }

    public function isValidModel(string $provider, string $model): bool
    {
        return isset(self::PROVIDERS[$provider])
            && array_key_exists($model, config("ai.providers.$provider.models", []));
    }

    /** @return array<string, mixed> */
    public function actionConfig(string $action): array
    {
        $config = config("ai.actions.$action");
        if (! is_array($config)) {
            throw new InvalidArgumentException("Unknown AI action [$action].");
        }

        return $config;
    }
}
