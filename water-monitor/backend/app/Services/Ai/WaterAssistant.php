<?php

namespace App\Services\Ai;

use App\Models\AiInsight;
use App\Models\SubUnit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Natural-language assistant over the same measured snapshot.
 * Answers questions like "why did my bill go up?" or "is this a leak?".
 */
class WaterAssistant
{
    public function __construct(
        private readonly WaterAnalyst $analyst,
        private readonly DeepSeekClient $client,
    ) {}

    public function ask(SubUnit $unit, string $question): array
    {
        $question = trim($question);
        $context = $this->analyst->buildContext($unit);

        if (! $this->client->enabled() || ! $unit->ai_enabled) {
            return [
                'source' => 'rules',
                'answer' => $this->ruleBasedAnswer($context),
            ];
        }

        try {
            $response = $this->client->chat([
                ['role' => 'system', 'content' => $this->systemPrompt()],
                ['role' => 'user', 'content' => "DATA:\n".json_encode($context, JSON_UNESCAPED_SLASHES)."\n\nQUESTION: ".$question],
            ]);

            $this->log($unit, $question, $response['content'], $response);

            return ['source' => 'deepseek', 'answer' => $response['content']];
        } catch (Throwable $e) {
            Log::warning('AI chat fell back', ['error' => $e->getMessage()]);

            return ['source' => 'rules', 'answer' => $this->ruleBasedAnswer($context)];
        }
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You are a helpful water-usage assistant for a Malaysian landlord/tenant.
Answer only from the DATA JSON supplied with the question. Quote litres, L/min and RM.
If the data cannot answer the question, say what is missing instead of guessing.
Keep answers under 120 words, in plain English, no markdown tables.
PROMPT;
    }

    private function ruleBasedAnswer(array $ctx): string
    {
        $f = $ctx['forecast'] ?? [];
        $percent = round((float) ($f['percent_used'] ?? 0), 1);
        $projected = round((float) ($f['projected_percent'] ?? 0), 1);
        $daily = round((float) ($f['projected_daily_average'] ?? 0), 1);
        $limit = (float) ($ctx['unit']['monthly_limit_litres'] ?? 0);
        $active = collect($ctx['recent_alerts'] ?? [])->where('status', 'active')->count();

        return sprintf(
            'You have used %.1f L of your %.0f L monthly limit (%.1f%%). '.
            'Recent daily use is about %.1f L/day, which projects to %.1f%% by month end. '.
            'There %s %d active alert%s. (DeepSeek is not configured, so this is a rule-based summary.)',
            (float) ($f['month_to_date_litres'] ?? 0),
            $limit,
            $percent,
            $daily,
            $projected,
            $active === 1 ? 'is' : 'are',
            $active,
            $active === 1 ? '' : 's'
        );
    }

    private function log(SubUnit $unit, string $question, string $answer, array $response): void
    {
        AiInsight::create([
            'sub_unit_id' => $unit->id,
            'kind' => 'chat',
            'model' => $response['model'] ?? null,
            'prompt_tokens' => $response['prompt_tokens'] ?? 0,
            'completion_tokens' => $response['completion_tokens'] ?? 0,
            'payload' => ['question' => $question],
            'content' => $answer,
            'created_at' => now(),
        ]);
    }
}
