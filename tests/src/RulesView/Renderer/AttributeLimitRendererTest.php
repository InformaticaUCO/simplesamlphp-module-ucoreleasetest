<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeLimitRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeLimitRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeLimitRenderer();
    }


    public function testKeepsOnlyTheListedAttributes(): void
    {
        $this->assertSame(
            "Remove every attribute except:\n  uid\n  mail",
            $this->rendered(['class' => 'core:AttributeLimit', 'uid', 'mail']),
        );
    }


    public function testLimitsTheValuesOfAnAttribute(): void
    {
        $this->assertSame(
            "Remove every attribute except:\n  uid\n  eduPersonAffiliation, only the values \"member\", \"staff\"",
            $this->rendered(['uid', 'eduPersonAffiliation' => ['member', 'staff']]),
        );
    }


    public function testValuesCanBeRegexesOrIgnoreCase(): void
    {
        $this->assertSame(
            "Remove every attribute except:\n"
            . "  a, only the values matching \"/^x/\"\n"
            . '  b, only the values "Y" (ignoring case)',
            $this->rendered(['a' => ['regex' => true, '/^x/'], 'b' => ['ignoreCase' => true, 'Y']]),
        );
    }


    public function testAttributeNamesCanBeRegexes(): void
    {
        $this->assertSame(
            "Remove every attribute except:\n  Attributes whose name matches \"/^eduPerson/\"",
            $this->rendered(['/^eduPerson/' => ['nameIsRegex' => true]]),
        );
    }


    public function testWithoutAListTheMetadataDecides(): void
    {
        $this->assertSame(
            'Keep only the attributes the SP or IdP metadata allows; remove nothing if it lists none.',
            $this->rendered(['class' => 'core:AttributeLimit']),
        );
    }


    public function testDefaultListIsTheFallbackForTheMetadata(): void
    {
        $this->assertSame(
            "Keep only the attributes the SP or IdP metadata allows; when it lists none, remove every attribute "
            . "except:\n  uid",
            $this->rendered(['default' => true, 'uid']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render([5]));
        $this->assertNull($this->renderer()->render(['a' => 'x']));
    }
}
