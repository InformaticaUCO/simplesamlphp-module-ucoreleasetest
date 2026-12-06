<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

enum FilterStatus
{
    case Ran;
    case PreconditionFalse;
    case Skipped;
    case Failed;
    /** An authorize:Authorize filter denied access: the login stops there */
    case Denied;
}
