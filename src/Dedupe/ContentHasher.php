<?php

declare(strict_types=1);

namespace OziCrawler\Dedupe;

class ContentHasher
{
    /**
     * SHA256 hashing for exact dedupe
     */
    public function hash(string $html): string
    {
        return hash('sha256', $this->normalize($html));
    }

    /**
     * Content text normalize
     * 
     * normalize(html):
     *  text = strip_tags(html)
     *  text = html_entity_decode(text)
     *  text = lowercase
     *  text = replace [^a-z0-9 letterunicode] → ' '
     *  text = collapse whitespace
     *  text = trim
     */
    public function normalize(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_strtolower($text, 'UTF-8');
        
        // replace [^a-z0-9 letterunicode] → ' '
        // We use \p{L} for any letter in any language and \p{N} for any kind of numeric character
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
        
        // collapse whitespace
        $text = preg_replace('/\s+/', ' ', $text);
        
        return trim($text);
    }
}
