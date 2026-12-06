<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function is_string;

final class ScopeFromAttributeRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [, $options] = Text::split($config);
        $source = $options['sourceAttribute'] ?? null;
        $target = $options['targetAttribute'] ?? null;
        if (!is_string($source) || !is_string($target)) {
            return null;
        }

        return [new Sentence(
            'Set %target% to the part after the @ of the first value of %source%, when it has one and %target% '
            . 'has no values yet.',
            ['%source%' => $source, '%target%' => $target],
        )];
    }
}
