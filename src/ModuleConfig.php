<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use SimpleSAML\Configuration;

final class ModuleConfig
{
    /**
     * module_ucoreleasetest.php, or an empty configuration when the installation has none.
     */
    public static function load(): Configuration
    {
        return Configuration::getOptionalConfig('module_ucoreleasetest.php');
    }
}
