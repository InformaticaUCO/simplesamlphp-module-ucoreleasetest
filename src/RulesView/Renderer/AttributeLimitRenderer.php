<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

final class AttributeLimitRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        $default = false;
        $entries = [];
        foreach ($config as $key => $value) {
            if ($key === 'class' || (is_string($key) && str_starts_with($key, '%'))) {
                continue;
            }
            if ($key === 'default') {
                $default = (bool) $value;
            } elseif (is_int($key)) {
                if (!is_string($value)) {
                    return null;
                }
                $entries[] = new Sentence('%attribute%', ['%attribute%' => $value]);
            } elseif (!is_array($value)) {
                return null;
            } else {
                $entries[] = self::entry($key, $value);
            }
        }

        if ($entries === []) {
            return [new Sentence(
                'Keep only the attributes the SP or IdP metadata allows; remove nothing if it lists none.',
            )];
        }

        return [new Sentence(
            $default
                ? 'Keep only the attributes the SP or IdP metadata allows; when it lists none, remove every '
                    . 'attribute except:'
                : 'Remove every attribute except:',
            [],
            $entries,
        )];
    }


    /**
     * @param array<mixed> $value
     */
    private static function entry(string $name, array $value): Sentence
    {
        $isRegex = ($value['nameIsRegex'] ?? false) === true;
        $values = [];
        foreach ($value as $key => $pattern) {
            if (is_int($key) && is_string($pattern)) {
                $values[] = $pattern;
            }
        }

        $params = ['%attribute%' => $name, '%pattern%' => '"' . $name . '"', '%values%' => Text::quoted($values)];
        $head = $isRegex ? 'Attributes whose name matches %pattern%' : '%attribute%';
        if ($values === []) {
            return new Sentence($head, $params);
        }
        if (($value['regex'] ?? false) === true) {
            return new Sentence($head . ', only the values matching %values%', $params);
        }

        return new Sentence(
            $head . (($value['ignoreCase'] ?? false) === true
                ? ', only the values %values% (ignoring case)'
                : ', only the values %values%'),
            $params,
        );
    }
}
