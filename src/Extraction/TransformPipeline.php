<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

use OziCrawler\Extraction\Transform\TransformInterface;

class TransformPipeline
{
    /**
     * @var array<string, TransformInterface>
     */
    private array $transforms = [];

    public function __construct(array $transforms = [])
    {
        foreach ($transforms as $name => $transform) {
            $this->register($name, $transform);
        }
    }

    public function register(string $name, TransformInterface $transform): void
    {
        $this->transforms[$name] = $transform;
    }

    /**
     * Run a pipeline of transforms on a value.
     *
     * @param mixed $value
     * @param array $pipelineConfig Array of ['op' => 'name', ...]
     * @return mixed
     */
    public function process(mixed $value, array $pipelineConfig): mixed
    {
        foreach ($pipelineConfig as $config) {
            $op = $config['op'] ?? null;
            if (!$op || !isset($this->transforms[$op])) {
                continue;
            }

            $value = $this->transforms[$op]->transform($value, $config);
        }

        return $value;
    }
}
