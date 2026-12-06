<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeMapRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeMapRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeMapRenderer();
    }


    public function testRenamesAttributes(): void
    {
        $this->assertSame(
            "Rename uid to eppn.\nRename mail to email, mail2.",
            $this->rendered(['class' => 'core:AttributeMap', 'uid' => 'eppn', 'mail' => ['email', 'mail2']]),
        );
    }


    public function testDuplicateFlagKeepsTheOriginal(): void
    {
        $this->assertSame(
            'Copy uid to eppn, keeping uid too.',
            $this->rendered(['%duplicate', 'uid' => 'eppn']),
        );
    }


    public function testMapFilesAreNamed(): void
    {
        $this->assertSame(
            'Rename attributes as the map file name2oid says.',
            $this->rendered(['name2oid']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['uid' => 5]));
        $this->assertNull($this->renderer()->render([['nested']]));
    }
}
