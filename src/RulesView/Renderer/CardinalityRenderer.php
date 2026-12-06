<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

final class CardinalityRenderer implements FilterRenderer
{
    /** Per kind of range: the sentence that stops the login, and the one that only logs a warning */
    private const array RANGES = [
        'exactly' => [
            'The number of values of %attribute% must be exactly %min%; otherwise the login is stopped with an error.',
            'The number of values of %attribute% must be exactly %min%; otherwise a warning is logged.',
        ],
        'between' => [
            'The number of values of %attribute% must be between %min% and %max%; otherwise the login is stopped '
            . 'with an error.',
            'The number of values of %attribute% must be between %min% and %max%; otherwise a warning is logged.',
        ],
        'atMost' => [
            'The number of values of %attribute% must be at most %max%; otherwise the login is stopped with an error.',
            'The number of values of %attribute% must be at most %max%; otherwise a warning is logged.',
        ],
        'atLeast' => [
            'The number of values of %attribute% must be at least %min%; otherwise the login is stopped with an '
            . 'error.',
            'The number of values of %attribute% must be at least %min%; otherwise a warning is logged.',
        ],
    ];


    #[\Override]
    public function render(array $config): ?array
    {
        $ignored = $config['%ignoreEntities'] ?? [];
        $ignoredEntities = Text::strings($ignored);
        if ($ignoredEntities === null) {
            return null;
        }

        $sentences = [];
        foreach ($config as $attribute => $rules) {
            // Other % options, such as %precondition, are removed by SimpleSAMLphp before the filter runs
            if ($attribute === 'class' || (is_string($attribute) && str_starts_with($attribute, '%'))) {
                continue;
            }
            if (!is_string($attribute) || !is_array($rules)) {
                return null;
            }
            $sentence = self::rule($attribute, $rules);
            if ($sentence === null) {
                return null;
            }
            $sentences[] = $sentence;
        }
        if ($sentences === []) {
            return null;
        }
        if ($ignoredEntities !== []) {
            $sentences[] = Text::ignoredEntities($ignoredEntities);
        }

        return $sentences;
    }


    /**
     * @param array<mixed> $rules
     */
    private static function rule(string $attribute, array $rules): ?Sentence
    {
        $min = $rules[0] ?? $rules['min'] ?? null;
        $max = $rules[1] ?? $rules['max'] ?? null;
        if (
            ($min !== null && (!is_int($min) || $min < 0))
            || ($max !== null && !is_int($max))
            || ($min !== null && $max !== null && $min > $max)
        ) {
            return null;
        }
        $min ??= 0;

        $kind = match (true) {
            $max === null => 'atLeast',
            $min === $max => 'exactly',
            $min === 0 => 'atMost',
            default => 'between',
        };
        $warn = array_key_exists('warn', $rules) && (bool) $rules['warn'];

        return new Sentence(
            self::RANGES[$kind][(int) $warn],
            ['%attribute%' => $attribute, '%min%' => (string) $min, '%max%' => (string) ($max ?? '')],
        );
    }
}
