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
 * Gemini provider per docs/08-ai-rewrite-engine.md §8.4.2.
 * Uses systemInstruction (Gemini has no 'system' role) and responseSchema
 * for native JSON enforcement.
 */
final class GeminiProvider implements AiProvider
{
    public function __construct(
        private HttpClient $http,
        private Logger $logger
    ) {}

    public function id(): string
    {
        return 'gemini';
    }

    public function callJson(
        ModelProfile $model,
        string $apiKey,
        ?object $proxy,
        string $systemPrompt,
        string $userPrompt,
        array $jsonSchema
    ): AiResult {
        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            $model->model,
            urlencode($apiKey)
        );

        $generation = [
            'temperature'     => $model->params['temperature']     ?? 0.7,
            'topP'            => $model->params['top_p']           ?? 1.0,
            'maxOutputTokens' => $model->params['max_tokens']      ?? 4096,
        ];
        if ($model->supportsJsonMode) {
            $generation['responseMimeType'] = 'application/json';
            $generation['responseSchema']   = $this->geminiSchema($jsonSchema);
        }

        $body = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => $generation,
        ];

        $payload = Json::encode($body);
        $request = new HttpRequest($endpoint, 'POST', [
            'Content-Type' => 'application/json',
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
        $text = (string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
        if ($text === '') {
            $blocked = $data['promptFeedback']['blockReason'] ?? null;
            if ($blocked) {
                return AiResult::error('ai.content_filter', 'Blocked: ' . $blocked);
            }
            return AiResult::error('ai.empty_response', 'Empty');
        }

        $parsed = json_decode($text, true);
        if (!is_array($parsed)) {
            return new AiResult(
                rawText: $text,
                parsedJson: [],
                jsonValid: false,
                httpStatus: $resp->status,
                durationMs: $duration,
                errorCode: 'ai.invalid_json',
                errorMessage: 'JSON parse failed',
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

    /**
     * Gemini's responseSchema is a subset of JSON Schema — strip unsupported
     * properties like $schema, additionalProperties, format, etc.
     */
    private function geminiSchema(array $schema): array
    {
        $out = [];
        foreach ($schema as $k => $v) {
            if (in_array($k, ['$schema', 'additionalProperties', 'format', 'minLength', 'maxLength', 'minItems', 'maxItems'], true)) {
                continue;
            }
            if ($k === 'properties' && is_array($v)) {
                $props = [];
                foreach ($v as $name => $sub) {
                    $props[$name] = is_array($sub) ? $this->geminiSchema($sub) : $sub;
                }
                $out['properties'] = $props;
            } elseif ($k === 'items' && is_array($v)) {
                $out['items'] = $this->geminiSchema($v);
            } else {
                $out[$k] = $v;
            }
        }
        // Gemini wants type in UPPERCASE? Actually accepts lowercase too. Leave as-is.
        return $out;
    }
}
