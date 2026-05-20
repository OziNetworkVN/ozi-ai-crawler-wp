<?php

declare(strict_types=1);

namespace OziCrawler\Publish;

use OziCrawler\Settings\Settings;

class SeoMetaWriter
{
    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Write SEO metadata for a post
     *
     * @param int $postId
     * @param array $rewrittenJson
     */
    public function write(int $postId, array $rewrittenJson): void
    {
        $seo = $rewrittenJson['seo'] ?? [];
        $social = $rewrittenJson['social'] ?? [];

        $mappings = [
            // Internal -> [Yoast, RankMath]
            '_ozc_meta_title'       => ['_yoast_wpseo_title', 'rank_math_title'],
            '_ozc_meta_description' => ['_yoast_wpseo_metadesc', 'rank_math_description'],
            '_ozc_meta_keywords'    => ['_yoast_wpseo_metakeywords', 'rank_math_focus_keyword'],
            '_ozc_og_title'         => ['_yoast_wpseo_opengraph-title', 'rank_math_facebook_title'],
            '_ozc_og_description'   => ['_yoast_wpseo_opengraph-description', 'rank_math_facebook_description'],
            '_ozc_og_image'         => ['_yoast_wpseo_opengraph-image', 'rank_math_facebook_image'],
            '_ozc_twitter_card'     => ['_yoast_wpseo_twitter-card-type', 'rank_math_twitter_card_type'],
        ];

        $data = [
            '_ozc_meta_title'       => $seo['meta_title'] ?? '',
            '_ozc_meta_description' => $seo['meta_description'] ?? '',
            '_ozc_meta_keywords'    => is_array($seo['keywords'] ?? null) ? implode(', ', $seo['keywords']) : ($seo['keywords'] ?? ''),
            '_ozc_og_title'         => $social['og_title'] ?? '',
            '_ozc_og_description'   => $social['og_description'] ?? '',
            '_ozc_og_image'         => $social['og_image_url'] ?? '',
            '_ozc_twitter_card'     => $social['twitter_card'] ?? 'summary_large_image',
        ];

        $useYoast = (bool) $this->settings->get('seo_alias_yoast', true);
        $useRankMath = (bool) $this->settings->get('seo_alias_rankmath', true);

        foreach ($data as $internalKey => $value) {
            if (empty($value)) continue;

            update_post_meta($postId, $internalKey, $value);

            if ($useYoast) {
                update_post_meta($postId, $mappings[$internalKey][0], $value);
            }

            if ($useRankMath) {
                // For focus keywords, Rank Math might expect them differently, but let's stick to simple mapping for now
                update_post_meta($postId, $mappings[$internalKey][1], $value);
            }
        }
    }
}
