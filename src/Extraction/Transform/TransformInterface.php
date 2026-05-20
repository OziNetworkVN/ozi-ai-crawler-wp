<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

interface TransformInterface
{
    /**
     * @param mixed $value
     * @param array $options
     * @return mixed
     */
    public function transform(mixed $value, array $options = []): mixed;
}
