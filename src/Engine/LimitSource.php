<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SimpleSAML\Module\core\Auth\Process\AttributeLimit;

use function array_filter;
use function array_key_exists;
use function array_unique;
use function count;
use function implode;
use function is_array;
use function is_int;
use function is_string;

use const ARRAY_FILTER_USE_BOTH;

/**
 * Where a core:AttributeLimit takes its list from when the list is not in its own configuration, as
 * AttributeLimit::process() decides it: the SP's `attributes`/`attributesRegex` metadata, else the IdP's.
 */
final readonly class LimitSource
{
    public const string SP = 'sp';

    public const string IDP = 'idp';

    /** The SP gives one of `attributes` and `attributesRegex`, the IdP the other */
    public const string SP_AND_IDP = 'sp-idp';

    /** No SP chosen: the list depends on the SP */
    public const string EACH_SP = 'each-sp';

    /** No list anywhere: the filter removes nothing */
    public const string NONE = 'none';


    /**
     * @param list<string> $attributes The list in force, as `name`, `name: value, value` or `pattern (regex)`
     * @param bool $fallback The filter has a list of its own, used only when the metadata have none ('default')
     */
    private function __construct(
        public string $origin,
        public array $attributes = [],
        public bool $fallback = false,
    ) {
    }


    /**
     * @param array<mixed> $filterConfig
     * @param array<mixed> $idpMetadata
     * @param array<mixed>|null $spMetadata Null when no SP is chosen
     * @return self|null Null when the filter is not an AttributeLimit or its own list, already in its card, applies
     */
    public static function of(array $filterConfig, array $idpMetadata, ?array $spMetadata): ?self
    {
        $class = $filterConfig['class'] ?? null;
        if (!is_string($class) || FilterClass::canonical($class) !== AttributeLimit::class) {
            return null;
        }
        $isDefault = (bool) ($filterConfig['default'] ?? false);
        $ownList = array_filter(
            $filterConfig,
            static fn (mixed $value, int|string $key): bool => is_int($key) || ($key !== 'default' && is_array($value)),
            ARRAY_FILTER_USE_BOTH,
        ) !== [];
        if ($ownList && !$isDefault) {
            return null;
        }
        if ($spMetadata === null) {
            return new self(self::EACH_SP, fallback: $ownList);
        }

        $attributes = self::fromMetadata('attributes', $spMetadata, $idpMetadata);
        $regex = self::fromMetadata('attributesRegex', $spMetadata, $idpMetadata);
        if ($attributes === [] && $regex === []) {
            return $ownList ? null : new self(self::NONE);
        }
        $origins = array_unique([
            ...($attributes === [] ? [] : [array_key_exists('attributes', $spMetadata) ? self::SP : self::IDP]),
            ...($regex === [] ? [] : [array_key_exists('attributesRegex', $spMetadata) ? self::SP : self::IDP]),
        ]);

        return new self(
            count($origins) === 1 ? $origins[0] : self::SP_AND_IDP,
            [...self::labels($attributes), ...self::labels($regex, true)],
        );
    }


    /**
     * @param array<mixed> $spMetadata
     * @param array<mixed> $idpMetadata
     * @return array<mixed>
     */
    private static function fromMetadata(string $key, array $spMetadata, array $idpMetadata): array
    {
        $list = array_key_exists($key, $spMetadata) ? $spMetadata[$key] : ($idpMetadata[$key] ?? []);

        return is_array($list) ? $list : [];
    }


    /**
     * @param array<mixed> $list
     * @return list<string>
     */
    private static function labels(array $list, bool $regex = false): array
    {
        $labels = [];
        foreach ($list as $key => $value) {
            $name = is_int($key) ? (is_string($value) ? $value : '') : $key;
            if ($name === '') {
                continue;
            }
            $values = is_int($key) || !is_array($value)
                ? []
                : array_filter($value, static fn (mixed $v, int|string $k): bool => is_string($v) && $k !== 'nameIsRegex', ARRAY_FILTER_USE_BOTH);
            $labels[] = $name . ($regex ? ' (regex)' : '') . ($values === [] ? '' : ': ' . implode(', ', $values));
        }

        return $labels;
    }
}
