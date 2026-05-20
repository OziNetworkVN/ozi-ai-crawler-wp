<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class HtmlPurifyTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }

        // Using wp_kses for purification as per §6.9
        $allowed_tags = $this->getAllowedTags();
        
        return wp_kses($value, $allowed_tags);
    }

    protected function getAllowedTags(): array
    {
        return [
            'p'          => [],
            'br'         => [],
            'strong'     => [],
            'em'         => [],
            'a'          => [
                'href'  => [],
                'title' => [],
            ],
            'h2'         => [],
            'h3'         => [],
            'h4'         => [],
            'ul'         => [],
            'ol'         => [],
            'li'         => [],
            'blockquote' => [],
            'img'        => [
                'src'    => [],
                'alt'    => [],
                'srcset' => [],
            ],
            'figure'     => [],
            'figcaption' => [],
            'table'      => [],
            'thead'      => [],
            'tbody'      => [],
            'tr'         => [],
            'th'         => [
                'colspan' => [],
                'rowspan' => [],
            ],
            'td'         => [
                'colspan' => [],
                'rowspan' => [],
            ],
            'code'       => [],
            'pre'        => [],
        ];
    }
}
