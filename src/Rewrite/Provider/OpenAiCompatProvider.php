<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite\Provider;

use OziCrawler\Observability\Logger;
use OziCrawler\Rewrite\AiResult;
use OziCrawler\Rewrite\ModelProfile;
use OziCrawler\Routing\HttpClient;
use OziCrawler\Routing\HttpRequest;
use OziCrawler\Support\Json;

/**
 * OpenAI-compatible provider per docs/08-ai-rewrite-engine.md §8.4.1.
 * Works with OpenAI, OpenRouter, Groq, DeepSeek, Together, vLLM, Ollama.
 */
final class OpenAiCompatProvider implements AiProvider
{
    public function __construct(
        private HttpClient $http,
        private Logger $logger
    ) {}

    public function id(): string
    {
        return 'openai_compat';
    }

    public function callJson(
        ModelProfile $model,
        string $apiKey,
        ?object $proxy,
        string $systemPrompt,
        string $userPrompt,
        array $jsonSchema
    ): AiResult {
        $endpoint = rtrim($model->endpoint ?: 'https://api.openai.com', '/') . '/v1/chat/completions';

        // If model doesn't natively support response_format=json_object, append
        // strict reminder to system prompt and parse defensively.
        $finalSystem = $systemPrompt;
        if (!$model->supportsJsonMode) {
            $finalSystem .= "\n\nIMPORTANT: Reply with a SINGLE valid JSON object ONLY. No markdown fences, no commentary.";
        }

        $body = [
            'model'    => $model->model,
            'messages' => [
                ['role' => 'system', 'content' => $finalSystem],
                ['role' => 'user',   'content' => $userPrompt],
            ],
        ];
        foreach ($model->params as $k => $v) {
            $body[$k] = $v;
        }
        if ($model->supportsJsonMode && !isset($body['response_format'])) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $headers = [
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type'  => 'application/json',
        ];
        // OpenRouter recommended headers
        if (str_contains($endpoint, 'openrouter.ai')) {
            $headers['HTTP-Referer'] = function_exists('home_url') ? home_url() : '';
            $headers['X-Title']      = 'OziCrawler';
        }

        $payload = Json::encode($body);
        $request = new HttpRequest($endpoint, 'POST', $headers, $payload);

        $start = microtime(true);
        $resp = $this->http->send($request, [
            'timeout' => $model->timeoutSeconds,
            'proxy'   => $proxy,
        ]);
        $duration = (microtime(true) - $start) * 1000.0;

        if ($resp->hasError()) {
            return AiResult::error('ai.network_error', (string) $resp->errorMessage());
        }

        if ($resp->status === 401 || $resp->status === 403) {
            return AiResult::error('ai.http_' . $resp->status, 'Auth failed', $resp->status);
        }
        if ($resp->status === 429) {
            return AiResult::error('ai.http_429', 'Rate limited', 429, $resp->retryAfterSeconds());
        }
        if ($resp->status >= 500) {
            return AiResult::error('ai.http_5xx', 'Provider error: ' . substr($resp->body, 0, 200), $resp->status);
        }
        if (!$resp->isSuccess()) {
            return AiResult::error('ai.http_4xx', 'HTTP ' . $resp->status . ': ' . substr($resp->body, 0, 200), $resp->status);
        }

        $data = json_decode($resp->body, true);
        if (!is_array($data)) {
            return AiResult::error('ai.invalid_json', 'Provider envelope not JSON');
        }
        $content = (string) ($data['choices'][0]['message']['content'] ?? '');
        if ($content === '') {
            return AiResult::error('ai.empty_response', 'Empty content from provider');
        }

        $parsed = $this->extractJson($content);
        if ($parsed === null) {
            return new AiResult(
                rawText: $content,
                parsedJson: [],
                jsonValid: false,
                httpStatus: $resp->status,
                durationMs: $duration,
                errorCode: 'ai.invalid_json',
                errorMessage: 'Could not parse JSON from response',
                promptChars: strlen($payload),
                responseChars: strlen($resp->body)
            );
        }

        return new AiResult(
            rawText: $content,
            parsedJson: $parsed,
            jsonValid: true,
            httpStatus: $resp->status,
            durationMs: $duration,
            promptChars: strlen($payload),
            responseChars: strlen($resp->body)
        );
    }

    /** Extract first valid JSON object from a response, tolerating markdown fences. */
    private function extractJson(string $text): ?array
    {
        $text = trim($text);
        // Strip ```json ... ``` fences
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $text, $m)) {
            $text = $m[1];
        }
        $decoded = json_decode($text, true);
        if (is_array($decoded)) return $decoded;

        // Greedy: find first { ... } balanced
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $sub = substr($text, $start, $end - $start + 1);
            $decoded = json_decode($sub, true);
            if (is_array($decoded)) return $decoded;
        }
        return null;
    }
}
