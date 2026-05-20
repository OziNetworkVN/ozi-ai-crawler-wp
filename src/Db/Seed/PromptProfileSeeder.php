<?php

declare(strict_types=1);

namespace OziCrawler\Db\Seed;

use OziCrawler\Db\Database;
use OziCrawler\Rewrite\DefaultJsonSchema;

/**
 * Seed 6 built-in prompt profiles per docs/09-prompt-and-model-profiles.md §9.2.4.
 * Idempotent — runs once flagged by option `ozc_seed_done`.
 */
final class PromptProfileSeeder
{
    public function __construct(private Database $db) {}

    public function runIfNeeded(): void
    {
        if (get_option('ozc_seed_done') === '1') {
            return;
        }
        $schema = DefaultJsonSchema::asJsonString();

        foreach ($this->profiles() as $name => $profile) {
            $this->insertIfNew($name, $profile['description'], $profile['system'], $profile['user'], $schema);
        }
        update_option('ozc_seed_done', '1');
    }

    private function insertIfNew(string $name, string $desc, string $system, string $user, string $schema): void
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_prompt_profiles');
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM `{$table}` WHERE name = %s LIMIT 1",
            $name
        ));
        if ($exists > 0) return;

        $this->db->insert('prompt_profiles', [
            'name'                 => $name,
            'description'          => $desc,
            'system_prompt'        => $system,
            'user_prompt_template' => $user,
            'output_json_schema'   => $schema,
            'variables_json'       => '{}',
            'is_active'            => 1,
            'created_at'           => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<string, array{description:string, system:string, user:string}> */
    private function profiles(): array
    {
        return [
            'vi_news_rewrite_v1' => [
                'description' => 'Vietnamese news rewrite — natural, ~70% unique, JSON strict.',
                'system'      => $this->baseSystem('vi'),
                'user'        => "Viết lại bài sau theo phong cách bản địa Việt Nam, độ dài tương đương:\n\nTitle: {{title}}\n\nContent:\n{{content}}\n\nNgôn ngữ: {{language}}.\nTrả về JSON theo schema.",
            ],
            'en_news_rewrite_v1' => [
                'description' => 'English news rewrite — natural, ~70% unique, JSON strict.',
                'system'      => $this->baseSystem('en'),
                'user'        => "Rewrite the following article in natural English, keep the meaning and facts, similar length:\n\nTitle: {{title}}\n\nContent:\n{{content}}\n\nReturn JSON per the schema.",
            ],
            'vi_humanize_v1' => [
                'description' => 'Vietnamese humanize — make AI-generated text feel natural.',
                'system'      => $this->baseSystem('vi') . "\n\nTập trung làm văn phong tự nhiên, như người Việt viết.",
                'user'        => "Viết lại đoạn sau cho tự nhiên, mượt mà, mang giọng bản địa:\n\n{{content}}\n\nTrả JSON.",
            ],
            'seo_safe_rewrite_v1' => [
                'description' => 'SEO-safe rewrite — keep keywords, optimize meta.',
                'system'      => $this->baseSystem('auto') . "\n\nGiữ keyword chính. SEO meta tối ưu cho click-through.",
                'user'        => "Rewrite preserving SEO keywords:\n\nTitle: {{title}}\nContent: {{content}}\nReturn JSON with optimized seo.meta_title, seo.meta_description.",
            ],
            'listicle_compress_v1' => [
                'description' => 'Compress into listicle format with H2/H3 + bullets.',
                'system'      => $this->baseSystem('auto') . "\n\nOutput content as a listicle: H2 sections + bullet points + short intro.",
                'user'        => "Convert this article into a listicle:\n\n{{title}}\n\n{{content}}\n\nReturn JSON.",
            ],
            'translate_and_rewrite_v1' => [
                'description' => 'Translate to target_lang (custom var) then rewrite naturally.',
                'system'      => "You are a professional translator + editor. Translate to {{custom.target_lang}}, then rewrite naturally. Return JSON ONLY.",
                'user'        => "Translate + rewrite to {{custom.target_lang}}:\n\n{{title}}\n\n{{content}}",
            ],
        ];
    }

    private function baseSystem(string $lang): string
    {
        $langLabel = match ($lang) {
            'vi' => 'Vietnamese',
            'en' => 'English',
            default => 'the source language (or as specified in user prompt)',
        };
        return "You are a professional editor.\n"
             . "TASK:\n"
             . "1. Rewrite the article NATURALLY, do NOT copy verbatim.\n"
             . "2. Preserve meaning, facts, numbers.\n"
             . "3. Output MUST be a SINGLE VALID JSON OBJECT matching the schema described in the user prompt.\n"
             . "4. Do NOT wrap JSON in markdown code fences.\n"
             . "5. Do NOT add any text outside JSON.\n"
             . "6. Output language: {$langLabel}.\n\n"
             . "QUALITY RULES:\n"
             . "- Title catchy, under 70 chars.\n"
             . "- Content valid HTML using <p>, <h2>, <h3>, <ul>, <ol>.\n"
             . "- NO <script>, <iframe>, <style>.\n"
             . "- Excerpt 120-160 chars.\n"
             . "- SEO meta_title 50-65 chars, meta_description 140-160 chars.\n"
             . "- Tags 3-8 short keywords.";
    }
}
