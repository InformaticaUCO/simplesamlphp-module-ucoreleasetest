<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeCopyRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeCopyRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeCopyRenderer();
    }


    public function testCopiesToOneOrSeveralDestinations(): void
    {
        $this->assertSame(
            "Copy the values of uid to eppn, replacing any it has.\n"
            . 'Copy the values of mail to email, mail2, replacing any they have.',
            $this->rendered(['class' => 'core:AttributeCopy', 'uid' => 'eppn', 'mail' => ['email', 'mail2']]),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['uid' => 5]));
        $this->assertNull($this->renderer()->render(['uid']));
    }
}
