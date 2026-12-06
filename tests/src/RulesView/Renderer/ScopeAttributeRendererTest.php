<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\ScopeAttributeRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class ScopeAttributeRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new ScopeAttributeRenderer();
    }


    public function testAppendsTheScopeToEachSourceValue(): void
    {
        $this->assertSame(
            'For each value of uid, add "value@scope" to eduPersonPrincipalName, taking the scope from each '
            . 'value of mail (the part after the @, if it has one).',
            $this->rendered([
                'scopeAttribute' => 'mail',
                'sourceAttribute' => 'uid',
                'targetAttribute' => 'eduPersonPrincipalName',
            ]),
        );
    }


    public function testOnlyIfEmptyAddsACondition(): void
    {
        $this->assertStringEndsWith(
            "\nOnly when eppn has no values yet.",
            $this->rendered([
                'scopeAttribute' => 'mail',
                'sourceAttribute' => 'uid',
                'targetAttribute' => 'eppn',
                'onlyIfEmpty' => true,
            ]),
        );
    }


    public function testWithoutOnlyIfEmptyThereIsNoCondition(): void
    {
        $this->assertStringNotContainsString('Only when', $this->rendered([
            'scopeAttribute' => 'mail',
            'sourceAttribute' => 'uid',
            'targetAttribute' => 'eppn',
            'onlyIfEmpty' => false,
        ]));
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['scopeAttribute' => 'mail', 'sourceAttribute' => 'uid']));
    }
}
