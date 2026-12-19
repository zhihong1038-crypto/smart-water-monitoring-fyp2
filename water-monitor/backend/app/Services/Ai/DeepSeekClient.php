<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin DeepSeek (OpenAI-compatible) chat client.
 *
 * Everything is configuration driven so the same code works against
 * api.deepseek.com or any OpenAI-compatible gateway:
 *
 *   DEEPSEEK_API_KEY=sk-...
 *   DEEPSEEK_BASE_URL=https://api.deepseek.com
 *   DEEPSEEK_MODEL=deepseek-chat
 */
class DeepSeekClient
{
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self(config('water.ai'));
    }

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false)
            && ! empty($this->config['key']);
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{content: string, model: string, prompt_tokens: int, completion_tokens: int}
     */
    public function chat(array $messages, array $options = []): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('DeepSeek is not configured (missing DEEPSEEK_API_KEY).');
        }

        $payload = array_merge([
            'model' => $this->config['model'],
            'messages' => $messages,
            'temperature' => $this->config['temperature'] ?? 0.2,
            'max_tokens' => $this->config['max_tokens'] ?? 900,
            'stream' => false,
        ], $options);

        $response = Http::withToken($this->config['key'])
            ->timeout($this->config['timeout'] ?? 45)
            ->acceptJson()
            ->asJson()
            ->post($this->config['base_url'].'/chat/completions', $payload);

        if ($response->failed()) {
            Log::warning('DeepSeek request failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException('DeepSeek HTTP '.$response->status());
        }

        $json = $response->json();
        $content = data_get($json, 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('DeepSeek returned an empty completion.');
        }

        return [
            'content' => trim($content),
            'model' => data_get($json, 'model', $this->config['model']),
            'prompt_tokens' => (int) data_get($json, 'usage.prompt_tokens', 0),
            'completion_tokens' => (int) data_get($json, 'usage.completion_tokens', 0),
        ];
    }

    /**
     * Ask for a JSON object and decode it, tolerating ```json fences.
     */
    public function chatJson(array $messages, array $options = []): array
    {
        $options['response_format'] = ['type' => 'json_object'];

        $result = $this->chat($messages, $options);
        $text = $result['content'];

        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m)) {
            $text = $m[1];
        } elseif (preg_match('/(\{.*\})/s', $text, $m)) {
            $text = $m[1];
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('DeepSeek did not return valid JSON.');
        }

        $result['json'] = $decoded;

        return $result;
    }
}
