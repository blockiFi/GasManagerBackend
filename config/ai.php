<?php

/*
|--------------------------------------------------------------------------
| AI providers and actions
|--------------------------------------------------------------------------
|
| "providers" lists the AI vendors the app can call and the models an admin
| may pick for each. "actions" lists every place the app uses AI. Each action
| has a default provider/model that is used until an admin picks something
| else in the admin panel (stored in the ai_action_settings table).
|
| To offer a new model, add it to the provider's "models" list.
| To add a new AI action, add it here and call AIManager::run('<key>', ...).
|
*/

return [

    'providers' => [
        'openai' => [
            'label' => 'OpenAI',
            'models' => [
                'gpt-4.1' => 'GPT-4.1',
                'gpt-4.1-mini' => 'GPT-4.1 mini',
                'gpt-4.1-nano' => 'GPT-4.1 nano',
                'gpt-4o' => 'GPT-4o',
                'gpt-4o-mini' => 'GPT-4o mini',
            ],
        ],
        'anthropic' => [
            'label' => 'Claude (Anthropic)',
            'models' => [
                'claude-opus-5-5' => 'Claude Opus 5.5',
                'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
                'claude-haiku-5-5' => 'Claude Haiku 5.5',
            ],
            // Claude models think before answering and those tokens count
            // towards max_tokens, so Claude gets a larger output allowance.
            'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
        ],
    ],

    'actions' => [
        'meter_reading' => [
            'label' => 'Meter reading from photo',
            'description' => 'Reads the closing KG and amount from a photo of the dispenser display (in-app upload and WhatsApp bot).',
            'default_provider' => 'openai',
            'default_model' => 'gpt-4.1',
            'max_tokens' => 300,
        ],
    ],

];
