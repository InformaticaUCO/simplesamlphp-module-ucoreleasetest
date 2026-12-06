<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeAddRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeAddRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeAddRenderer();
    }


    public function testAddsValuesKeepingExistingOnes(): void
    {
        $this->assertSame(
            'Add "member", "staff" to eduPersonAffiliation, keeping its existing values.',
            $this->rendered(['class' => 'core:AttributeAdd', 'eduPersonAffiliation' => ['member', 'staff']]),
        );
    }


    public function testAScalarValueIsOneValue(): void
    {
        $this->assertSame(
            'Add "es" to schacHomeOrganization, keeping its existing values.',
            $this->rendered(['schacHomeOrganization' => 'es']),
        );
    }


    public function testReplaceFlagOverwritesTheAttribute(): void
    {
        $this->assertSame(
            "Set a to \"1\", replacing its existing values.\nSet b to \"2\", replacing its existing values.",
            $this->rendered(['class' => 'core:AttributeAdd', '%replace', 'a' => '1', 'b' => ['2']]),
        );
    }


    public function testIgnoresTheFilterOptionsThatAreNotAttributes(): void
    {
        $this->assertSame(
            'Add "x" to a, keeping its existing values.',
            $this->rendered(['class' => 'core:AttributeAdd', '%name' => 'N', '%precondition' => 'true', 'a' => 'x']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['a' => [['nested']]]));
        $this->assertNull($this->renderer()->render(['%unknown']));
    }
}
