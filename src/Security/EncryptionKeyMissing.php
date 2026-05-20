<?php

declare(strict_types=1);

namespace OziCrawler\Security;

final class EncryptionKeyMissing extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('OZC_ENCRYPTION_KEY is not defined or invalid in wp-config.php');
    }
}
