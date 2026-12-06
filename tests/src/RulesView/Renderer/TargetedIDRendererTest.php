<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\TargetedIDRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class TargetedIDRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new TargetedIDRenderer();
    }


    public function testGeneratesAPerSpIdentifier(): void
    {
        $this->assertSame(
            'Set eduPersonTargetedID to an opaque identifier derived from uid, different for each IdP and SP pair.',
            $this->rendered(['identifyingAttribute' => 'uid']),
        );
    }


    public function testNameIdForm(): void
    {
        $this->assertSame(
            "Set eduPersonTargetedID to an opaque identifier derived from uid, different for each IdP and SP pair.\n"
            . 'The identifier is a SAML 2.0 persistent NameID instead of a plain string.',
            $this->rendered(['identifyingAttribute' => 'uid', 'nameId' => true]),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render([]));
        $this->assertNull($this->renderer()->render(['identifyingAttribute' => '']));
        $this->assertNull($this->renderer()->render(['identifyingAttribute' => 'uid', 'nameId' => 'yes']));
    }
}
