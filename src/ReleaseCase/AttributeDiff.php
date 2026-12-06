<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use function array_key_exists;
use function array_keys;
use function array_values;

/**
 * Exact comparison of the attributes a case expects with those the SP receives.
 */
final readonly class AttributeDiff
{
    /**
     * @param array<string, list<mixed>> $missing Expected but not released
     * @param array<string, list<mixed>> $extra Released but not expected
     * @param array<string, array{expected: list<mixed>, released: list<mixed>}> $different Released with other values
     */
    public function __construct(
        public array $missing = [],
        public array $extra = [],
        public array $different = [],
    ) {
    }


    /**
     * @param array<string, list<mixed>> $expected
     * @param array<string, mixed> $released
     */
    public static function between(array $expected, array $released): self
    {
        $missing = [];
        $extra = [];
        $different = [];
        foreach (array_keys($expected + $released) as $name) {
            $name = (string) $name;
            if (!array_key_exists($name, $released)) {
                $missing[$name] = $expected[$name];
                continue;
            }
            $values = array_values((array) $released[$name]);
            if (!array_key_exists($name, $expected)) {
                $extra[$name] = $values;
            } elseif ($values !== $expected[$name]) {
                $different[$name] = ['expected' => $expected[$name], 'released' => $values];
            }
        }

        return new self($missing, $extra, $different);
    }


    public function isEmpty(): bool
    {
        return $this->missing === [] && $this->extra === [] && $this->different === [];
    }
}
