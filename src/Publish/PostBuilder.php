<?php

declare(strict_types=1);

namespace OziCrawler\Publish;

use OziCrawler\Support\Arr;

class PostBuilder
{
    /**
     * Build wp_insert_post arguments from rewritten JSON
     *
     * @param array $rewrittenJson
     * @param array $sourceConfig
     * @return array
     */
    public function build(array $rewrittenJson, mixed $context = null): array
    {
        // $context may be an array (source config) or a Draft object — both optional.
        $cfg = is_array($context) ? $context : [];
        $postType   = $cfg['post_type']   ?? apply_filters('ozc_publish_post_type', 'post', $context);
        $postStatus = $cfg['post_status'] ?? 'publish';
        $postAuthor = $cfg['post_author'] ?? (int) apply_filters('ozc_publish_post_author', 1, $context);

        $title = $rewrittenJson['title'] ?? '';
        $content = $rewrittenJson['content'] ?? '';
        $excerpt = $rewrittenJson['excerpt'] ?? '';
        $slug = $rewrittenJson['slug'] ?? '';

        if (empty($slug) && !empty($title)) {
            $slug = sanitize_title($title);
        }

        $args = [
            'post_title'   => $title,
            'post_content' => $content,
            'post_excerpt' => $excerpt,
            'post_name'    => $slug,
            'post_type'    => $postType,
            'post_status'  => $postStatus,
            'post_author'  => $postAuthor,
        ];

        // Handle taxonomies
        $taxonomies = [];
        $metadata = $rewrittenJson['metadata'] ?? [];

        if (!empty($metadata['categories'])) {
            $taxonomies['category'] = $this->prepareTerms($metadata['categories'], 'category');
        }

        if (!empty($metadata['tags'])) {
            $taxonomies['post_tag'] = $this->prepareTerms($metadata['tags'], 'post_tag');
        }

        if (!empty($taxonomies)) {
            $args['tax_input'] = $taxonomies;
        }

        return $args;
    }

    private function prepareTerms(array|string $terms, string $taxonomy): array
    {
        if (is_string($terms)) {
            $terms = array_map('trim', explode(',', $terms));
        }

        $termIds = [];
        foreach ($terms as $termName) {
            $term = get_term_by('name', $termName, $taxonomy);
            if (!$term) {
                $newTerm = wp_insert_term($termName, $taxonomy);
                if (!is_wp_error($newTerm)) {
                    $termIds[] = $newTerm['term_id'];
                }
            } else {
                $termIds[] = $term->term_id;
            }
        }

        return $termIds;
    }
}
