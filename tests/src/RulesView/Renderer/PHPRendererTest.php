<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\PHPRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class PHPRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new PHPRenderer();
    }


    public function testShowsTheCode(): void
    {
        $sentences = $this->renderer()->render(['class' => 'core:PHP', 'code' => "\$attributes['a'] = ['b'];\n"]);

        $this->assertNotNull($sentences);
        $this->assertCount(1, $sentences);
        $this->assertSame('Run this PHP code on the attributes:', $sentences[0]->plain());
        $this->assertSame("\$attributes['a'] = ['b'];\n", $sentences[0]->code);
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render([]));
        $this->assertNull($this->renderer()->render(['code' => ['x']]));
    }
}
