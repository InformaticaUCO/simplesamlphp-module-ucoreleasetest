<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function is_string;

final class AttributeMapRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        $duplicate = false;
        $files = [];
        foreach ($flags as $flag) {
            if (!is_string($flag)) {
                return null;
            }
            if ($flag === '%duplicate') {
                $duplicate = true;
            } else {
                $files[] = $flag;
            }
        }

        $sentences = [];
        foreach ($options as $source => $destination) {
            $destinations = Text::strings($destination);
            if ($destinations === null) {
                return null;
            }
            $sentences[] = new Sentence(
                $duplicate
                    ? 'Copy %source% to %destinations%, keeping %source% too.'
                    : 'Rename %source% to %destinations%.',
                ['%source%' => $source, '%destinations%' => Text::names($destinations)],
            );
        }
        foreach ($files as $file) {
            $sentences[] = new Sentence('Rename attributes as the map file %file% says.', ['%file%' => $file]);
        }

        return $sentences === [] ? null : $sentences;
    }
}
