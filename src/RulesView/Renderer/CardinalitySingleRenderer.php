<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function array_shift;
use function is_array;
use function is_string;

final class CardinalitySingleRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [, $options] = Text::split($config);
        $options['ignoreEntities'] ??= $config['%ignoreEntities'] ?? [];

        $lists = [];
        foreach (['singleValued', 'firstValue', 'flatten', 'ignoreEntities'] as $name) {
            $value = $options[$name] ?? [];
            $lists[$name] = is_array($value) ? Text::strings($value) : null;
            unset($options[$name]);
            if ($lists[$name] === null) {
                return null;
            }
        }
        $separator = $options['flattenWith'] ?? ';';
        unset($options['flattenWith']);
        if (is_array($separator)) {
            $separator = array_shift($separator);
        }
        if ($options !== [] || !is_string($separator)) {
            return null;
        }

        $sentences = [];
        if ($lists['singleValued'] !== []) {
            $sentences[] = new Sentence(
                'Stop the login with an error when any of %attributes% has more than one value.',
                ['%attributes%' => Text::names($lists['singleValued'])],
            );
        }
        if ($lists['firstValue'] !== []) {
            $sentences[] = new Sentence(
                'Keep only the first value of %attributes% wherever there are several.',
                ['%attributes%' => Text::names($lists['firstValue'])],
            );
        }
        if ($lists['flatten'] !== []) {
            $sentences[] = new Sentence(
                'Join the values of %attributes% into a single value, separated by %separator%.',
                ['%attributes%' => Text::names($lists['flatten']), '%separator%' => Text::quoted([$separator])],
            );
        }
        if ($sentences === []) {
            return null;
        }
        if ($lists['ignoreEntities'] !== []) {
            $sentences[] = Text::ignoredEntities($lists['ignoreEntities']);
        }

        return $sentences;
    }
}
