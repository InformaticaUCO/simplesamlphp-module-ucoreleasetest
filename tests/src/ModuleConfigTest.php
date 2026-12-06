<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;

final class ModuleConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
    }


    public function testAnInstallationWithoutModuleConfigGetsAnEmptyOne(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . __DIR__ . '/../fixtures/installation/config');
        Configuration::clearInternalState();

        $this->assertSame([], ModuleConfig::load()->toArray());
    }
}
