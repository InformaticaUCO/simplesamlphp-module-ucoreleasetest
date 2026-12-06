<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;

use function is_scalar;

final class PHPRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        $code = $config['code'] ?? null;
        if (!is_scalar($code)) {
            return null;
        }

        return [new Sentence('Run this PHP code on the attributes:', [], [], (string) $code)];
    }
}
