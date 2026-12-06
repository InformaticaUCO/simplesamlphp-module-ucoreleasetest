<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function array_is_list;
use function count;
use function in_array;
use function is_array;
use function is_string;

final class AttributeConditionalAddRenderer implements FilterRenderer
{
    /** Per value condition: the line for one attribute, and whether any attribute is enough */
    private const array VALUE_CONDITIONS = [
        'attrValueIsAny' => ['%attribute% is one of %values%', true],
        'attrValueIsAll' => ['%attribute% has all of the values %values%', false],
        'attrValueIsRegexAny' => ['%attribute% has a value matching any of %values%', true],
        'attrValueIsRegexAll' => ['every value of %attribute% matches one of %values%', false],
    ];


    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        foreach ($flags as $flag) {
            if (!in_array($flag, ['%replace', '%nodupe', '%anycondition'], true)) {
                return null;
            }
        }
        $attributes = $options['attributes'] ?? null;
        $conditions = $options['conditions'] ?? [];
        unset($options['attributes'], $options['conditions']);
        if ($options !== [] || !is_array($attributes) || $attributes === [] || !is_array($conditions)) {
            return null;
        }

        $actions = [];
        foreach ($attributes as $attribute => $value) {
            $values = Text::strings($value);
            if (!is_string($attribute) || $values === null) {
                return null;
            }
            $actions[] = Text::add(
                $attribute,
                $values,
                in_array('%replace', $flags, true),
                in_array('%nodupe', $flags, true),
            );
        }
        if ($conditions === []) {
            return [new Sentence('Always:', [], $actions)];
        }

        $lines = [];
        foreach ($conditions as $name => $value) {
            $line = $this->condition((string) $name, $value);
            if ($line === null) {
                return null;
            }
            $lines[] = $line;
        }

        return [
            new Sentence(
                in_array('%anycondition', $flags, true) ? 'If any of these holds:' : 'If all of these hold:',
                [],
                $lines,
            ),
            new Sentence('Then:', [], $actions),
        ];
    }


    private function condition(string $name, mixed $value): ?Sentence
    {
        $params = ['%attributes%' => ''];
        $names = Text::strings($value);
        $message = match ($name) {
            'attrExistsAny' => 'Any of the attributes %attributes% exists',
            'attrExistsAll' => 'All of the attributes %attributes% exist',
            'attrExistsRegexAny' => 'An attribute whose name matches any of %attributes% exists',
            'attrExistsRegexAll' => 'For each of %attributes%, an attribute whose name matches it exists',
            default => null,
        };
        if ($message !== null) {
            if ($names === null || !is_array($value) || !array_is_list($value)) {
                return null;
            }
            $regex = $name === 'attrExistsRegexAny' || $name === 'attrExistsRegexAll';
            $params['%attributes%'] = $regex ? Text::quoted($names) : Text::names($names);

            return new Sentence($message, $params);
        }

        if (!isset(self::VALUE_CONDITIONS[$name]) || !is_array($value) || array_is_list($value)) {
            return null;
        }
        [$line, $any] = self::VALUE_CONDITIONS[$name];
        $children = [];
        foreach ($value as $attribute => $values) {
            $strings = is_array($values) ? Text::strings($values) : null;
            if ($strings === null) {
                return null;
            }
            $children[] = new Sentence(
                $line,
                ['%attribute%' => (string) $attribute, '%values%' => Text::quoted($strings)],
            );
        }
        if (count($children) === 1) {
            return $children[0];
        }

        return new Sentence($any ? 'At least one of:' : 'All of:', [], $children);
    }
}
