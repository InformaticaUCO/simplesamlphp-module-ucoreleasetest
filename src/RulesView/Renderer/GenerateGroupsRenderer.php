<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

final class GenerateGroupsRenderer implements FilterRenderer
{
    private const array DEFAULTS = ['eduPersonAffiliation', 'eduPersonOrgUnitDN', 'eduPersonEntitlement'];


    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        $attributes = $flags === [] ? self::DEFAULTS : Text::strings($flags);
        if ($attributes === null || $options !== []) {
            return null;
        }

        return [
            new Sentence(
                'Build groups from the values of %attributes% and store them in groups: each value gives a group '
                . 'named ATTRIBUTE-VALUE.',
                ['%attributes%' => Text::names($attributes)],
            ),
            new Sentence(
                'When eduPersonPrincipalName has a scope (the part after the @), also add the group realm-SCOPE '
                . 'and, for each value, a group named ATTRIBUTE-SCOPE-VALUE.',
            ),
        ];
    }
}
