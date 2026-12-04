<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiActionSetting;
use App\Services\AI\AIManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Lets admins choose which AI provider and model each AI action uses.
 */
class AiActionController extends AdminBaseController
{
    public function __construct(protected AIManager $ai) {}

    public function index()
    {
        return response()->json([
            'code' => 200,
            'data' => [
                'providers' => $this->providers(),
                'actions' => $this->actions(),
            ],
        ]);
    }

    public function update(Request $request, string $action)
    {
        if (! is_array(config("ai.actions.$action"))) {
            return response()->json(['code' => 404, 'errors' => ['AI action not found.']], 404);
        }

        $validator = Validator::make($request->all(), [
            'provider' => 'required|string|in:'.implode(',', array_keys(config('ai.providers', []))),
            'model' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $data = $validator->validated();
        if (! $this->ai->isValidModel($data['provider'], $data['model'])) {
            return response()->json(['code' => 400, 'errors' => ['That model is not available for the selected provider.']], 400);
        }

        $before = $this->ai->resolve($action);

        AiActionSetting::query()->updateOrCreate(
            ['action' => $action],
            [
                'provider' => $data['provider'],
                'model' => $data['model'],
                'updated_by' => $this->admin($request)->id,
            ],
        );

        $this->audit($request, 'ai_action.update', 'ai_action', $action, [
            'from' => $before['provider'].'/'.$before['model'],
            'to' => $data['provider'].'/'.$data['model'],
        ]);

        $updated = collect($this->actions())->firstWhere('key', $action);

        return response()->json(['code' => 200, 'data' => $updated]);
    }

    private function providers(): array
    {
        return collect(config('ai.providers', []))
            ->map(fn (array $provider, string $key) => [
                'key' => $key,
                'label' => $provider['label'],
                'configured' => $this->ai->provider($key)->isConfigured(),
                'models' => collect($provider['models'])
                    ->map(fn (string $label, string $id) => ['id' => $id, 'label' => $label])
                    ->values(),
            ])
            ->values()
            ->all();
    }

    private function actions(): array
    {
        $settings = AiActionSetting::query()->get()->keyBy('action');

        return collect(config('ai.actions', []))
            ->map(function (array $action, string $key) use ($settings) {
                $current = $this->ai->resolve($key);
                $setting = $settings->get($key);

                return [
                    'key' => $key,
                    'label' => $action['label'],
                    'description' => $action['description'] ?? null,
                    'provider' => $current['provider'],
                    'model' => $current['model'],
                    'is_default' => $current['source'] === 'default',
                    'default_provider' => $action['default_provider'],
                    'default_model' => $action['default_model'],
                    'updated_at' => $setting?->updated_at,
                ];
            })
            ->values()
            ->all();
    }
}
