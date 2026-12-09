<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use function array_filter;
use function array_is_list;
use function array_key_first;
use function array_key_last;
use function array_map;
use function array_values;
use function get_debug_type;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_object;
use function is_scalar;
use function is_string;
use function sprintf;

use const ARRAY_FILTER_USE_KEY;

/**
 * A filter's configuration as typed tokens for the rules cards: the same shape for every filter, core or custom.
 *
 * Takes a configuration already masked by RawConfig->mask().
 *
 * @phpstan-type Token array{text: string, attr: bool}
 * @phpstan-import-type Piece from \SimpleSAML\Module\ucoreleasetest\RulesView\PhpCode
 * @phpstan-type Row array{key: string, attr: bool, values: list<Token>, rows: list<mixed>, php: list<Piece>|null}
 */
final class ConfigTokens
{
    /** Attribute names shown as such when found as a key or a value */
    private const array KNOWN = [
        'cn', 'displayName', 'eduPersonAffiliation', 'eduPersonEntitlement', 'eduPersonPrincipalName',
        'eduPersonScopedAffiliation', 'eduPersonTargetedID', 'employeeNumber', 'givenName', 'mail',
        'o', 'ou', 'schacHomeOrganization', 'sn', 'uid', 'memberOf', 'telephoneNumber', 'title',
        'preferredLanguage', 'organizationName', 'commonName', 'surname',
    ];


    /**
     * @param array<mixed> $config
     * @return list<Row>
     */
    public static function rows(array $config): array
    {
        $rows = self::rowsOf($config);
        foreach ($rows as $i => $row) {
            $value = $config[$row['key']] ?? null;
            $isCode = $row['key'] === '%precondition'
                || ($row['key'] === 'code' && ($config['class'] ?? null) === 'core:PHP');
            if ($isCode && is_string($value)) {
                $rows[$i]['values'] = [];
                $rows[$i]['php'] = PhpCode::pieces($value);
            }
        }

        return $rows;
    }


    /**
     * @param array<mixed> $config
     * @return list<Row>
     */
    private static function rowsOf(array $config): array
    {
        $rows = [];
        $positional = array_filter($config, is_int(...), ARRAY_FILTER_USE_KEY);
        if ($positional !== []) {
            $first = array_key_first($positional);
            $last = array_key_last($positional);
            $rows[] = [
                'key' => $first === $last ? (string) $first : $first . '–' . $last,
                'attr' => false,
                'values' => array_values(array_map(self::token(...), $positional)),
                'rows' => [],
                'php' => null,
            ];
        }
        foreach ($config as $key => $value) {
            if (is_int($key) || $key === 'class') {
                continue;
            }
            $rows[] = self::row($key, $value);
        }

        return $rows;
    }


    /**
     * @return Row
     */
    private static function row(string $key, mixed $value): array
    {
        $row = ['key' => $key, 'attr' => self::isKnown($key), 'values' => [], 'rows' => [], 'php' => null];
        if (!is_array($value)) {
            $row['values'] = [self::token($value)];
        } elseif (array_is_list($value) && array_filter($value, is_array(...)) === []) {
            $row['values'] = array_map(self::token(...), $value);
        } else {
            $row['rows'] = self::rowsOf($value);
        }

        return $row;
    }


    /**
     * @return Token
     */
    private static function token(mixed $value): array
    {
        if (is_bool($value)) {
            return ['text' => $value ? 'true' : 'false', 'attr' => false];
        }
        if ($value === null) {
            return ['text' => 'null', 'attr' => false];
        }
        if (!is_scalar($value)) {
            return ['text' => is_object($value) ? sprintf('(%s)', get_debug_type($value)) : get_debug_type($value), 'attr' => false];
        }
        $text = (string) $value;

        return ['text' => $text, 'attr' => is_string($value) && self::isKnown($text)];
    }


    private static function isKnown(string $name): bool
    {
        return in_array($name, self::KNOWN, true);
    }
}
