<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Observability\AuditService;
use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Encryption;
use OziCrawler\Security\Nonce;

/**
 * First-run onboarding wizard per docs/16-admin-ux-pages.md §16.18.
 * 5 steps: Welcome+Legal → Encryption check → First key → First source → Done.
 */
final class OnboardingController
{
    public function __construct(private AuditService $audit) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) {
            wp_die(esc_html__('Insufficient permissions', 'ozicrawler'));
        }

        $this->handlePost();

        $step = isset($_GET['step']) ? max(1, min(5, (int) $_GET['step'])) : 1;
        if ($step >= 2 && !get_option('ozc_legal_accepted_at')) {
            $step = 1;
        }

        echo '<div class="wrap"><h1>OziCrawler — Onboarding</h1>';
        echo '<p>' . esc_html__('Step', 'ozicrawler') . " {$step} / 5</p>";

        switch ($step) {
            case 1: $this->step1Legal();      break;
            case 2: $this->step2Encryption(); break;
            case 3: $this->step3Key();        break;
            case 4: $this->step4Source();     break;
            case 5: $this->step5Done();       break;
        }

        echo '</div>';
    }

    private function handlePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
        if (!Nonce::verifyAdmin()) {
            wp_die(esc_html__('Invalid nonce', 'ozicrawler'));
        }

        $action = sanitize_text_field((string) ($_POST['ozc_action'] ?? ''));

        if ($action === 'accept_legal') {
            update_option('ozc_legal_accepted_at', gmdate('c'));
            update_option('ozc_legal_accepted_by', get_current_user_id());
            $this->audit->record('onboarding.legal_accepted');
            wp_safe_redirect(admin_url('admin.php?page=ozicrawler-onboarding&step=2'));
            exit;
        }

        if ($action === 'finish') {
            update_option('ozc_onboarding_completed', '1');
            $this->audit->record('onboarding.completed');
            wp_safe_redirect(admin_url('admin.php?page=ozicrawler'));
            exit;
        }
    }

    private function step1Legal(): void
    {
        ?>
        <h2><?php esc_html_e('Welcome & Legal', 'ozicrawler'); ?></h2>
        <p><?php esc_html_e('OziCrawler is a content operations engine: crawl multiple sources → AI rewrite → schedule publish.', 'ozicrawler'); ?></p>
        <div class="notice notice-warning"><p><strong>
            <?php esc_html_e('You are solely responsible for copyright, DMCA, and content rights of crawled material. The plugin is a tool only.', 'ozicrawler'); ?>
        </strong></p></div>
        <form method="post">
            <?php Nonce::adminField(); ?>
            <input type="hidden" name="ozc_action" value="accept_legal" />
            <label>
                <input type="checkbox" required />
                <?php esc_html_e('I understand and accept full legal responsibility for what I crawl and publish.', 'ozicrawler'); ?>
            </label>
            <p><button type="submit" class="button button-primary"><?php esc_html_e('Accept & Continue', 'ozicrawler'); ?></button></p>
        </form>
        <?php
    }

    private function step2Encryption(): void
    {
        $ok = Encryption::isAvailable();
        ?>
        <h2><?php esc_html_e('Encryption Key', 'ozicrawler'); ?></h2>
        <?php if ($ok): ?>
            <div class="notice notice-success"><p>
                <?php printf(esc_html__('Encryption key configured (fingerprint: %s)', 'ozicrawler'), '<code>' . esc_html((string) Encryption::keyFingerprint()) . '</code>'); ?>
            </p></div>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-onboarding&step=3')); ?>"><?php esc_html_e('Next: Add API key', 'ozicrawler'); ?></a></p>
        <?php else: ?>
            <p><?php esc_html_e('OZC_ENCRYPTION_KEY is required to store API keys and proxy credentials securely. Add the following line to your wp-config.php (above the "/* That\'s all... */" comment) and reload this page:', 'ozicrawler'); ?></p>
            <p><code style="display:block;padding:1em;background:#f6f7f7;word-break:break-all;">
                define('OZC_ENCRYPTION_KEY', '<?php echo esc_html(Encryption::generateKey()); ?>');
            </code></p>
            <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-onboarding&step=2')); ?>"><?php esc_html_e('Reload check', 'ozicrawler'); ?></a></p>
        <?php endif;
    }

    private function step3Key(): void
    {
        ?>
        <h2><?php esc_html_e('Add first API key', 'ozicrawler'); ?></h2>
        <p><?php esc_html_e('You can add an OpenAI / OpenRouter / Groq / Gemini / Anthropic key now, or skip and add later.', 'ozicrawler'); ?></p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-keys')); ?>"><?php esc_html_e('Open Keys page', 'ozicrawler'); ?></a>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-onboarding&step=4')); ?>"><?php esc_html_e('Skip', 'ozicrawler'); ?></a>
        </p>
        <?php
    }

    private function step4Source(): void
    {
        ?>
        <h2><?php esc_html_e('Add first source', 'ozicrawler'); ?></h2>
        <p><?php esc_html_e('Optional — you can configure your first crawl source now or later.', 'ozicrawler'); ?></p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-sources')); ?>"><?php esc_html_e('Open Sources page', 'ozicrawler'); ?></a>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ozicrawler-onboarding&step=5')); ?>"><?php esc_html_e('Skip', 'ozicrawler'); ?></a>
        </p>
        <?php
    }

    private function step5Done(): void
    {
        ?>
        <h2><?php esc_html_e('Done', 'ozicrawler'); ?></h2>
        <p><?php esc_html_e('You\'re ready. Visit the Dashboard to monitor health.', 'ozicrawler'); ?></p>
        <form method="post">
            <?php Nonce::adminField(); ?>
            <input type="hidden" name="ozc_action" value="finish" />
            <p><button type="submit" class="button button-primary"><?php esc_html_e('Open Dashboard', 'ozicrawler'); ?></button></p>
        </form>
        <?php
    }
}
