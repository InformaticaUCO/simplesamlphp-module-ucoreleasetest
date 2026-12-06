<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

enum NameSource
{
    /** The filter's own '%name' option, when SimpleSAMLphp supports it */
    case FilterOption;

    /** The 'names' map of the module configuration */
    case Config;

    case None;
}
