<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * Logging channel "tap" (config/logging.php) that installs the redaction processor.
 */
final class RedactSensitiveDataTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new RedactSensitiveData);
        }
    }
}
