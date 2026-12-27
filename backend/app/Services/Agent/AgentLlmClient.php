<?php

namespace App\Services\Agent;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class AgentLlmClient
{
    public function isExternalProviderEnabled(): bool
    {
        $provider = config('sirkula.agent.provider', 'deterministic');
        $apiKey = (string) config('sirkula.agent.api_key', '');

        return in_array($provider, ['openai', 'gemini'], true) && trim($apiKey) !== '';
    }

    /**
     * Request next assistant message or tool calls from configured external LLM provider.
     *
     * @return array{type: 'tool_calls'|'message', tool_calls?: array<int, array{id: string, name: string, arguments: array}>, content?: string, raw_message?: array}
     */
    public function chatWithTools(array $messages, array $tools = [], array $options = []): array
    {
        $provider = config('sirkula.agent.provider', 'deterministic');

        return match ($provider) {
            'openai' => $this->callOpenAi($messages, $tools, $options),
            'gemini' => $this->callGemini($messages, $tools, $options),
            default => throw new RuntimeException("Provider LLM '{$provider}' tidak memerlukan panggilan eksternal."),
        };
    }

    /**
     * Request strict JSON response from the configured LLM provider.
     */
    public function chatJson(array $messages, array $options = []): array
    {
        $options['json_mode'] = true;
        $options['temperature'] = $options['temperature'] ?? 0.1;

        $res = $this->chatWithTools($messages, [], $options);
        $raw = trim((string) ($res['content'] ?? ''));

        // Strip optional ```json ... ``` wrappers
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $raw, $m)) {
            $raw = trim($m[1]);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Respons JSON LLM tidak valid.');
        }

        return $decoded;
    }

    /**
     * Analyze an image + text prompt using Vision-capable model and return parsed JSON.
     */
    public function chatWithVision(string $prompt, string $mimeType, string $base64Data, array $options = []): array
    {
        $provider = config('sirkula.agent.provider', 'deterministic');
        $timeout = (int) ($options['timeout'] ?? config('sirkula.agent.timeout_seconds', 30));
        $apiKey = (string) config('sirkula.agent.api_key', '');
        $model = (string) ($options['model'] ?? config('sirkula.agent.vision_model') ?: config('sirkula.agent.model'));

        if ($provider === 'gemini') {
            $baseUrl = rtrim((string) (config('sirkula.agent.base_url') ?: 'https://generativelanguage.googleapis.com/v1beta'), '/');
            $response = Http::timeout($timeout)
                ->post("{$baseUrl}/models/{$model}:generateContent?key={$apiKey}", [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                                ['inlineData' => ['mimeType' => $mimeType, 'data' => $base64Data]],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (! $response->successful()) {
                throw new RuntimeException($this->sanitizeError("Gemini Vision API gagal ({$response->status()})"));
            }

            $raw = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
        } elseif ($provider === 'openai') {
            $baseUrl = rtrim((string) (config('sirkula.agent.base_url') ?: 'https://api.openai.com/v1'), '/');
            $response = Http::withToken($apiKey)
                ->timeout($timeout)
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$base64Data}"]],
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                throw new RuntimeException($this->sanitizeError("OpenAI Vision API gagal ({$response->status()})"));
            }

            $raw = trim((string) $response->json('choices.0.message.content', ''));
        } else {
            throw new RuntimeException("Provider '{$provider}' tidak mendukung analisis gambar eksternal.");
        }

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $raw, $m)) {
            $raw = trim($m[1]);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Respons JSON Vision LLM tidak valid.');
        }

        return $decoded;
    }

    public function sanitizeError(string $message): string
    {
        $apiKey = (string) config('sirkula.agent.api_key', '');
        if ($apiKey !== '') {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        $clean = preg_replace('/key=[^&\s]+/i', 'key=[REDACTED]', $message);

        return mb_substr((string) $clean, 0, 300);
    }

    private function callOpenAi(array $messages, array $tools, array $options): array
    {
        $baseUrl = rtrim((string) (config('sirkula.agent.base_url') ?: 'https://api.openai.com/v1'), '/');
        $apiKey = (string) config('sirkula.agent.api_key');
        $model = (string) ($options['model'] ?? config('sirkula.agent.model') ?: 'gpt-4o-mini');
        $timeout = (int) ($options['timeout'] ?? config('sirkula.agent.timeout_seconds', 30));

        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];

        if (isset($options['temperature'])) {
            $payload['temperature'] = (float) $options['temperature'];
        }

        if (! empty($options['json_mode']) && $tools === []) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if ($tools !== []) {
            $payload['tools'] = array_map(fn (array $t) => [
                'type' => 'function',
                'function' => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'parameters' => $t['parameters'],
                ],
            ], $tools);
            $payload['tool_choice'] = 'auto';
        }

        $response = Http::withToken($apiKey)
            ->timeout($timeout)
            ->post("{$baseUrl}/chat/completions", $payload);

        if (! $response->successful()) {
            throw new RuntimeException($this->sanitizeError("OpenAI API gagal ({$response->status()}): ".$response->body()));
        }

        $choice = $response->json('choices.0.message');
        if (! is_array($choice)) {
            throw new RuntimeException('Respons OpenAI tidak valid.');
        }

        if (! empty($choice['tool_calls'])) {
            $calls = [];
            foreach ($choice['tool_calls'] as $call) {
                $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $calls[] = [
                    'id' => (string) ($call['id'] ?? uniqid('tc_', true)),
                    'name' => (string) ($call['function']['name'] ?? ''),
                    'arguments' => is_array($args) ? $args : [],
                ];
            }

            return [
                'type' => 'tool_calls',
                'tool_calls' => $calls,
                'raw_message' => $choice,
            ];
        }

        return [
            'type' => 'message',
            'content' => (string) ($choice['content'] ?? ''),
            'raw_message' => $choice,
        ];
    }

    private function callGemini(array $messages, array $tools, array $options): array
    {
        $apiKey = (string) config('sirkula.agent.api_key');
        $model = (string) ($options['model'] ?? config('sirkula.agent.model') ?: 'gemini-2.5-flash');
        $timeout = (int) ($options['timeout'] ?? config('sirkula.agent.timeout_seconds', 30));
        $baseUrl = rtrim((string) (config('sirkula.agent.base_url') ?: 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $contents = [];
        $systemInstruction = null;

        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'system') {
                $systemInstruction = ['parts' => [['text' => (string) $msg['content']]]];
                continue;
            }

            if ($role === 'tool') {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [
                        [
                            'functionResponse' => [
                                'name' => (string) ($msg['name'] ?? 'tool'),
                                'response' => is_array($msg['content'])
                                    ? $msg['content']
                                    : (json_decode((string) $msg['content'], true) ?? ['result' => (string) $msg['content']]),
                            ],
                        ],
                    ],
                ];
                continue;
            }

            if ($role === 'assistant' && ! empty($msg['tool_calls'])) {
                $parts = [];
                foreach ($msg['tool_calls'] as $tc) {
                    $parts[] = [
                        'functionCall' => [
                            'name' => $tc['name'],
                            'args' => $tc['arguments'] === [] ? (object) [] : $tc['arguments'],
                        ],
                    ];
                }
                $contents[] = ['role' => 'model', 'parts' => $parts];
                continue;
            }

            $geminiRole = $role === 'assistant' ? 'model' : 'user';
            $contents[] = [
                'role' => $geminiRole,
                'parts' => [['text' => is_string($msg['content']) ? $msg['content'] : (string) json_encode($msg['content'])]],
            ];
        }

        $payload = [
            'contents' => $contents,
        ];

        if ($systemInstruction !== null) {
            $payload['systemInstruction'] = $systemInstruction;
        }

        $genConfig = [];
        if (isset($options['temperature'])) {
            $genConfig['temperature'] = (float) $options['temperature'];
        }
        if (! empty($options['json_mode']) && $tools === []) {
            $genConfig['responseMimeType'] = 'application/json';
        }
        if ($genConfig !== []) {
            $payload['generationConfig'] = $genConfig;
        }

        if ($tools !== []) {
            $declarations = array_map(fn (array $t) => [
                'name' => $t['name'],
                'description' => $t['description'],
                'parameters' => $t['parameters'],
            ], $tools);

            $payload['tools'] = [['functionDeclarations' => $declarations]];
        }

        $response = Http::timeout($timeout)
            ->post("{$baseUrl}/models/{$model}:generateContent?key={$apiKey}", $payload);

        if (! $response->successful()) {
            throw new RuntimeException($this->sanitizeError("Gemini API gagal ({$response->status()}): ".$response->body()));
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $toolCalls = [];
        $textParts = [];

        foreach ($parts as $part) {
            if (isset($part['functionCall'])) {
                $toolCalls[] = [
                    'id' => uniqid('gem_', true),
                    'name' => (string) $part['functionCall']['name'],
                    'arguments' => (array) ($part['functionCall']['args'] ?? []),
                ];
            } elseif (isset($part['text'])) {
                $textParts[] = $part['text'];
            }
        }

        if ($toolCalls !== []) {
            return [
                'type' => 'tool_calls',
                'tool_calls' => $toolCalls,
                'raw_message' => ['role' => 'assistant', 'tool_calls' => $toolCalls],
            ];
        }

        return [
            'type' => 'message',
            'content' => implode("\n", $textParts),
        ];
    }
}
