<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use function array_filter;
use function array_is_list;
use function array_map;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

/**
 * What the renderers share: reading a filter's configuration and formatting values for a sentence.
 */
final class Text
{
    /**
     * The flags (integer keys) and the options (string keys) of a filter entry, without the entry's own
     * 'class' and '%…' keys that every filter takes.
     *
     * @param array<mixed> $config
     * @return array{list<mixed>, array<string, mixed>}
     */
    public static function split(array $config): array
    {
        $flags = [];
        $options = [];
        foreach ($config as $key => $value) {
            if (is_int($key)) {
                $flags[] = $value;
            } elseif ($key !== 'class' && !str_starts_with($key, '%')) {
                $options[$key] = $value;
            }
        }

        return [$flags, $options];
    }


    /**
     * A string or a list of strings as a list; null for anything else.
     *
     * @return list<string>|null
     */
    public static function strings(mixed $value): ?array
    {
        if (is_string($value)) {
            return [$value];
        }
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $strings = array_values(array_filter($value, is_string(...)));

        return count($strings) === count($value) ? $strings : null;
    }


    /**
     * @param list<string> $names
     */
    public static function names(array $names): string
    {
        return implode(', ', $names);
    }


    /**
     * @param list<string> $values
     */
    public static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => '"' . $value . '"', $values));
    }


    /**
     * What AttributeAdd and AttributeConditionalAdd do with one attribute.
     *
     * @param list<string> $values
     */
    public static function add(string $attribute, array $values, bool $replace, bool $nodupe = false): Sentence
    {
        $params = ['%attribute%' => $attribute, '%values%' => self::quoted($values)];
        if ($replace) {
            return new Sentence('Set %attribute% to %values%, replacing its existing values.', $params);
        }

        return new Sentence(
            $nodupe
                ? 'Add %values% to %attribute%, keeping its existing values without repeating any.'
                : 'Add %values% to %attribute%, keeping its existing values.',
            $params,
        );
    }


    /**
     * @param list<string> $entities
     */
    public static function ignoredEntities(array $entities): Sentence
    {
        return new Sentence(
            'Assertions from %entities% are left as they are.',
            ['%entities%' => self::quoted($entities)],
        );
    }
}
