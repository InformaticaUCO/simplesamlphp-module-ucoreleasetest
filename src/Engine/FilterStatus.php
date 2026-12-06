<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

enum FilterStatus
{
    case Ran;
    case PreconditionFalse;
    case Skipped;
    case Failed;
}
