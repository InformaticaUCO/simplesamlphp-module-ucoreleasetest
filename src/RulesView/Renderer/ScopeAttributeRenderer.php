<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function is_string;

final class ScopeAttributeRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [, $options] = Text::split($config);
        $scope = $options['scopeAttribute'] ?? null;
        $source = $options['sourceAttribute'] ?? null;
        $target = $options['targetAttribute'] ?? null;
        if (!is_string($scope) || !is_string($source) || !is_string($target)) {
            return null;
        }

        $params = ['%scope%' => $scope, '%source%' => $source, '%target%' => $target];
        $sentences = [new Sentence(
            'For each value of %source%, add "value@scope" to %target%, taking the scope from each value of '
            . '%scope% (the part after the @, if it has one).',
            $params,
        )];
        if (($options['onlyIfEmpty'] ?? false) === true) {
            $sentences[] = new Sentence('Only when %target% has no values yet.', $params);
        }

        return $sentences;
    }
}
