<?php

declare(strict_types=1);

namespace OziCrawler\Media;

use OziCrawler\Routing\HttpClient;
use OziCrawler\Routing\HttpRequest;

final class ImageDownloader
{
    public const MAX_BYTES = 20 * 1024 * 1024; // §14.2 step 3
    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/avif',
    ];

    public function __construct(private HttpClient $httpClient) {}

    /**
     * @return array{path:string, mime_type:string, bytes:int}|null
     */
    public function download(string $url): ?array
    {
        $request = new HttpRequest($url, 'GET');
        $response = $this->httpClient->send($request, [
            'timeout' => 30,
        ]);

        if ($response->status !== 200) {
            return null;
        }

        $body = $response->body;
        if ($body === '') {
            return null;
        }

        $bytes = strlen($body);
        if ($bytes > self::MAX_BYTES) {
            return null;
        }

        $mimeType = (string) ($response->header('content-type') ?? '');
        // Trim "; charset=..." if any
        if ($mimeType !== '' && str_contains($mimeType, ';')) {
            $mimeType = trim(strstr($mimeType, ';', true));
        }

        if ($mimeType === '' || !str_starts_with($mimeType, 'image/')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = (string) $finfo->buffer($body);
        }

        if (!in_array($mimeType, self::ALLOWED_MIME, true)) {
            return null;
        }

        $tempFile = wp_tempnam($url);
        if (!$tempFile) {
            return null;
        }

        file_put_contents($tempFile, $body);

        return [
            'path'      => $tempFile,
            'mime_type' => $mimeType,
            'bytes'     => $bytes,
        ];
    }
}
