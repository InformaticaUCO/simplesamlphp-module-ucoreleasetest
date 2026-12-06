<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use function array_key_exists;
use function array_keys;
use function array_values;
use function in_array;
use function json_encode;
use function usort;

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
     * @param list<string> $absent Attributes that must not be released: they are extra when they are
     * @param bool $subset Attributes that are released and not expected are not extra
     * @param bool $ordered Values in another order are different
     */
    public static function between(
        array $expected,
        array $released,
        array $absent = [],
        bool $subset = false,
        bool $ordered = false,
    ): self {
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
                if (!$subset || in_array($name, $absent, true)) {
                    $extra[$name] = $values;
                }
            } elseif (!self::sameValues($expected[$name], $values, $ordered)) {
                $different[$name] = ['expected' => $expected[$name], 'released' => $values];
            }
        }

        return new self($missing, $extra, $different);
    }


    /**
     * @param list<mixed> $expected
     * @param list<mixed> $released
     */
    private static function sameValues(array $expected, array $released, bool $ordered): bool
    {
        if (!$ordered) {
            usort($expected, static fn (mixed $a, mixed $b): int => json_encode($a) <=> json_encode($b));
            usort($released, static fn (mixed $a, mixed $b): int => json_encode($a) <=> json_encode($b));
        }

        return $expected === $released;
    }


    public function isEmpty(): bool
    {
        return $this->missing === [] && $this->extra === [] && $this->different === [];
    }
}
