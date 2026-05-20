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
 * Anthropic provider per docs/08-ai-rewrite-engine.md §8.4.3.
 * No native JSON mode — enforce via system prompt + greedy JSON extraction.
 */
final class AnthropicProvider implements AiProvider
{
    private const VERSION = '2023-06-01';

    public function __construct(
        private HttpClient $http,
        private Logger $logger
    ) {}

    public function id(): string
    {
        return 'anthropic';
    }

    public function callJson(
        ModelProfile $model,
        string $apiKey,
        ?object $proxy,
        string $systemPrompt,
        string $userPrompt,
        array $jsonSchema
    ): AiResult {
        $endpoint = 'https://api.anthropic.com/v1/messages';

        $systemFinal = $systemPrompt
            . "\n\nIMPORTANT: Reply with a SINGLE valid JSON object ONLY. No markdown fences, no commentary, no preamble. The JSON MUST conform to this schema: "
            . Json::encode($jsonSchema);

        $body = [
            'model'      => $model->model,
            'max_tokens' => $model->params['max_tokens'] ?? 4096,
            'system'     => $systemFinal,
            'messages'   => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $model->params['temperature'] ?? 0.7,
        ];

        $payload = Json::encode($body);
        $request = new HttpRequest($endpoint, 'POST', [
            'x-api-key'         => $apiKey,
            'anthropic-version' => self::VERSION,
            'Content-Type'      => 'application/json',
        ], $payload);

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
            return AiResult::error('ai.http_5xx', substr($resp->body, 0, 200), $resp->status);
        }
        if (!$resp->isSuccess()) {
            return AiResult::error('ai.http_4xx', substr($resp->body, 0, 200), $resp->status);
        }

        $data = json_decode($resp->body, true);
        if (!is_array($data)) {
            return AiResult::error('ai.invalid_json', 'Envelope not JSON');
        }
        $text = (string) ($data['content'][0]['text'] ?? '');
        if ($text === '') {
            return AiResult::error('ai.empty_response', 'Empty');
        }

        $parsed = $this->extractJson($text);
        if ($parsed === null) {
            return new AiResult(
                rawText: $text,
                parsedJson: [],
                jsonValid: false,
                httpStatus: $resp->status,
                durationMs: $duration,
                errorCode: 'ai.invalid_json',
                errorMessage: 'Could not parse JSON',
                promptChars: strlen($payload),
                responseChars: strlen($resp->body)
            );
        }

        return new AiResult(
            rawText: $text,
            parsedJson: $parsed,
            jsonValid: true,
            httpStatus: $resp->status,
            durationMs: $duration,
            promptChars: strlen($payload),
            responseChars: strlen($resp->body)
        );
    }

    private function extractJson(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $text, $m)) {
            $text = $m[1];
        }
        $decoded = json_decode($text, true);
        if (is_array($decoded)) return $decoded;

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
