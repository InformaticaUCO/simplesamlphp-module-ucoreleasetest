<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;

use function array_map;
use function implode;

abstract class RendererTestCase extends TestCase
{
    abstract protected function renderer(): FilterRenderer;


    /**
     * @param array<mixed> $config
     */
    protected function rendered(array $config): string
    {
        $sentences = $this->renderer()->render($config);
        $this->assertNotNull($sentences);

        return implode("\n", array_map(static fn (Sentence $s): string => $s->plain(), $sentences));
    }
}
