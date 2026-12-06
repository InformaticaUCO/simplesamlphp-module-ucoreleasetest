<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

/**
 * An authorize:Authorize filter of the chain: its rules as the filter built them, and what it decided.
 */
final readonly class AuthorizeCheck
{
    /**
     * @param array<string, list<string>> $rules Patterns per attribute; any match decides
     * @param bool $deny Whether a match denies instead of allowing
     * @param bool $regex Whether patterns are regular expressions instead of exact values
     * @param array<string, list<string>> $spEntityIds SPs a rule is limited to, per attribute
     * @param list<string> $failedAttributes On denial, the attributes the filter blames
     */
    public function __construct(
        public FilterEntry $filter,
        public array $rules,
        public bool $deny,
        public bool $regex,
        public array $spEntityIds,
        public AuthorizeOutcome $outcome,
        public array $failedAttributes = [],
    ) {
    }
}
