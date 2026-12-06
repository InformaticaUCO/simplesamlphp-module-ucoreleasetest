<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\GenerateGroupsRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class GenerateGroupsRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new GenerateGroupsRenderer();
    }


    public function testBuildsGroupsFromTheListedAttributes(): void
    {
        $this->assertSame(
            "Build groups from the values of eduPersonAffiliation, o and store them in groups: each value gives "
            . "a group named ATTRIBUTE-VALUE.\n"
            . 'When eduPersonPrincipalName has a scope (the part after the @), also add the group realm-SCOPE '
            . 'and, for each value, a group named ATTRIBUTE-SCOPE-VALUE.',
            $this->rendered(['class' => 'core:GenerateGroups', 'eduPersonAffiliation', 'o']),
        );
    }


    public function testDefaultAttributes(): void
    {
        $this->assertStringStartsWith(
            'Build groups from the values of eduPersonAffiliation, eduPersonOrgUnitDN, eduPersonEntitlement and',
            $this->rendered(['class' => 'core:GenerateGroups']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render([5]));
        $this->assertNull($this->renderer()->render(['a' => 'b']));
    }
}
