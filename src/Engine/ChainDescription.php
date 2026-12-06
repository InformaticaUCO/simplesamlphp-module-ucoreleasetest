<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

final readonly class ChainDescription
{
    /**
     * @param string $idpEntityId The hosted IdP, origin of the IdP metadata filters
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\DescribedFilter> $filters In run order
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors Filter name problems
     */
    public function __construct(
        public string $idpEntityId,
        public array $filters,
        public array $errors = [],
    ) {
    }
}
