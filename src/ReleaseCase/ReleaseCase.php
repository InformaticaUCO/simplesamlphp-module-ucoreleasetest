<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

/**
 * "This SP, with these user attributes, receives exactly these attributes."
 */
final readonly class ReleaseCase
{
    /**
     * @param string $file The case file, relative to the cases path
     * @param string $name The case's key in the file
     * @param array<string, list<mixed>> $attributes The user's attributes
     * @param array<string, list<mixed>> $expected The attributes the SP must receive
     * @param list<string> $absent Attributes the SP must not receive
     * @param bool $subset Check only the expected and absent attributes, not that there are no others
     * @param bool $ordered Compare the order of each attribute's values
     */
    public function __construct(
        public string $file,
        public string $name,
        public string $spEntityId,
        public array $attributes,
        public array $expected,
        public array $absent = [],
        public bool $subset = false,
        public bool $ordered = false,
        public ?string $description = null,
    ) {
    }


    /**
     * File, SP and case: what a report shows to find the case.
     */
    public function label(): string
    {
        return "$this->file > $this->spEntityId > $this->name";
    }
}
