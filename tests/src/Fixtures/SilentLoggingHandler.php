<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use SimpleSAML\Configuration;
use SimpleSAML\Logger\LoggingHandlerInterface;

/**
 * Drops every message: some PHP builds print SimpleSAMLphp's log to the test output, which PHPUnit flags as risky.
 */
final class SilentLoggingHandler implements LoggingHandlerInterface
{
    public function __construct(?Configuration $config = null)
    {
    }


    public function log(int $level, string $string): void
    {
    }


    public function setLogFormat(string $format): void
    {
    }
}
