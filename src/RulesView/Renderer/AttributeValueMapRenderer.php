<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function in_array;
use function is_array;
use function is_string;

final class AttributeValueMapRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        $source = $options['sourceattribute'] ?? null;
        $target = $options['targetattribute'] ?? null;
        $map = $options['values'] ?? null;
        if (!is_string($source) || $source === '' || !is_string($target) || $target === '' || !is_array($map)) {
            return null;
        }
        $regex = in_array('%regex', $flags, true);

        $children = [];
        foreach ($map as $value => $matches) {
            $matches = Text::strings($matches);
            if ($matches === null) {
                return null;
            }
            $children[] = new Sentence(
                $regex
                    ? '%value% if %source% has a value matching any of %matches%'
                    : '%value% if %source% has any of the values %matches%',
                [
                    '%value%' => Text::quoted([(string) $value]),
                    '%source%' => $source,
                    '%matches%' => Text::quoted($matches),
                ],
            );
        }

        $params = ['%source%' => $source, '%target%' => $target];

        return [
            new Sentence('Map the values of %source% to %target%:', $params, $children),
            new Sentence(
                in_array('%replace', $flags, true)
                    ? 'The values replace those %target% already has.'
                    : 'The values are added to those %target% already has.',
                $params,
            ),
            new Sentence(
                in_array('%keep', $flags, true) ? '%source% is kept.' : '%source% is removed.',
                $params,
            ),
        ];
    }
}
