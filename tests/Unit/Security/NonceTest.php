<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Security;

use OziCrawler\Security\Nonce;
use PHPUnit\Framework\TestCase;

final class NonceTest extends TestCase
{
    public function testFieldNameIsStable(): void
    {
        $this->assertSame('_ozc_nonce', Nonce::fieldName());
    }

    public function testAdminActionConstant(): void
    {
        $this->assertSame('ozc_admin_form', Nonce::ADMIN_ACTION);
    }

    public function testAjaxActionPrefixesEndpoint(): void
    {
        $this->assertSame('ozc_ajax_save_source', Nonce::ajaxAction('save_source'));
    }
}
