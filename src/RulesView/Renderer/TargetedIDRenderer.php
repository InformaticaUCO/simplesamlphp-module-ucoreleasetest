<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function is_bool;
use function is_string;

final class TargetedIDRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [, $options] = Text::split($config);
        $attribute = $options['identifyingAttribute'] ?? null;
        $nameId = $options['nameId'] ?? false;
        if (!is_string($attribute) || $attribute === '' || !is_bool($nameId)) {
            return null;
        }

        $sentences = [new Sentence(
            'Set eduPersonTargetedID to an opaque identifier derived from %attribute%, different for each IdP '
            . 'and SP pair.',
            ['%attribute%' => $attribute],
        )];
        if ($nameId) {
            $sentences[] = new Sentence('The identifier is a SAML 2.0 persistent NameID instead of a plain string.');
        }

        return $sentences;
    }
}
