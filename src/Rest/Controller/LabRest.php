<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Rest\Guard;
use OziCrawler\Security\Sanitizer;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Extraction Lab REST per §17.2.2 + §5.6.
 * Synchronous fetch + selector test (timeout 15s).
 */
final class LabRest
{
    public function __construct(private ExtractionService $extractor) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/lab/test', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'test'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function test(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: $request->get_params();
        $url    = Sanitizer::url($params['url'] ?? '');
        $mode   = Sanitizer::enum($params['mode'] ?? 'single', ['list', 'single'], 'single');
        $config = Sanitizer::json($params['config'] ?? null) ?? [];

        if ($url === '') {
            return new WP_REST_Response(['code' => 'ozc_invalid_input', 'message' => 'url required'], 422);
        }

        $start = microtime(true);
        try {
            $result = $this->extractor->testSelector($url, array_merge([
                'mode' => $mode,
            ], $config));
            $result['duration_ms'] = (int) ((microtime(true) - $start) * 1000);
            return new WP_REST_Response($result, 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'code'    => 'ozc_lab_error',
                'message' => substr($e->getMessage(), 0, 500),
            ], 502);
        }
    }
}
