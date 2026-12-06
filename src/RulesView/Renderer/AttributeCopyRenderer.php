<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function count;

final class AttributeCopyRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        if ($flags !== []) {
            return null;
        }

        $sentences = [];
        foreach ($options as $source => $destination) {
            $destinations = Text::strings($destination);
            if ($destinations === null) {
                return null;
            }
            $sentences[] = new Sentence(
                count($destinations) === 1
                    ? 'Copy the values of %source% to %destinations%, replacing any it has.'
                    : 'Copy the values of %source% to %destinations%, replacing any they have.',
                ['%source%' => $source, '%destinations%' => Text::names($destinations)],
            );
        }

        return $sentences === [] ? null : $sentences;
    }
}
