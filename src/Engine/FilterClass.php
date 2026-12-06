<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use function explode;
use function ltrim;
use function str_contains;

final class FilterClass
{
    /**
     * The class SimpleSAMLphp loads for a filter, so 'module:Name' and its ::class spelling compare equal.
     * Mapped as Module::resolveClass does, without loading anything, so it works for modules not installed.
     */
    public static function canonical(string $class): string
    {
        if (!str_contains($class, ':')) {
            return ltrim($class, '\\');
        }
        [$module, $name] = explode(':', $class, 2);

        return 'SimpleSAML\\Module\\' . $module . '\\Auth\\Process\\' . $name;
    }
}
