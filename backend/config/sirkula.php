<?php

return [
    'simulation_mode' => (bool) env('SIRKULA_SIMULATION_MODE', true),
    'currency' => 'IDR',
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'agent' => [
        // Supported: deterministic, openai, gemini
        'provider' => env('SIRKULA_LLM_PROVIDER', 'deterministic'),
        'api_key' => env('SIRKULA_LLM_API_KEY', ''),
        'model' => env('SIRKULA_LLM_MODEL', 'gemini-2.5-flash'),
        'vision_model' => env('SIRKULA_LLM_VISION_MODEL', 'gemini-2.5-flash'),
        'base_url' => env('SIRKULA_LLM_BASE_URL', ''),
        'max_steps' => (int) env('SIRKULA_AGENT_MAX_STEPS', 25),
        'timeout_seconds' => (int) env('SIRKULA_AGENT_TIMEOUT_SECONDS', 30),
        'intent_enabled' => (bool) env('SIRKULA_AI_INTENT_ENABLED', true),
        'draft_enabled' => (bool) env('SIRKULA_AI_DRAFT_ENABLED', true),
        // workflow | hybrid
        'mode' => env('SIRKULA_AI_MODE', 'workflow'),
        'max_messages_per_run' => (int) env('SIRKULA_AGENT_MAX_MESSAGES', 20),
    ],
];
