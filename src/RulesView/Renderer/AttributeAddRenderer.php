<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

final class AttributeAddRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        foreach ($flags as $flag) {
            if ($flag !== '%replace') {
                return null;
            }
        }

        $sentences = [];
        foreach ($options as $attribute => $value) {
            $values = Text::strings($value);
            if ($values === null) {
                return null;
            }
            $sentences[] = Text::add($attribute, $values, $flags !== []);
        }

        return $sentences === [] ? null : $sentences;
    }
}
