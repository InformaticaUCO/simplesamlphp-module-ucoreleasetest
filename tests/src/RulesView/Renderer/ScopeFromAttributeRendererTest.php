<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\ScopeFromAttributeRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class ScopeFromAttributeRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new ScopeFromAttributeRenderer();
    }


    public function testTakesTheScopeOfTheFirstValue(): void
    {
        $this->assertSame(
            'Set scope to the part after the @ of the first value of eppn, when it has one '
            . 'and scope has no values yet.',
            $this->rendered(['sourceAttribute' => 'eppn', 'targetAttribute' => 'scope']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['sourceAttribute' => 'eppn']));
        $this->assertNull($this->renderer()->render(['sourceAttribute' => 'eppn', 'targetAttribute' => ['x']]));
    }
}
