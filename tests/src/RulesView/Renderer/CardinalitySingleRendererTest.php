<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\CardinalitySingleRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class CardinalitySingleRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new CardinalitySingleRenderer();
    }


    public function testDescribesEachTreatment(): void
    {
        $this->assertSame(
            "Stop the login with an error when any of uid has more than one value.\n"
            . "Keep only the first value of mail, cn wherever there are several.\n"
            . 'Join the values of o into a single value, separated by "|".',
            $this->rendered([
                'singleValued' => ['uid'],
                'firstValue' => ['mail', 'cn'],
                'flatten' => ['o'],
                'flattenWith' => '|',
            ]),
        );
    }


    public function testFlattensWithASemicolonByDefault(): void
    {
        $this->assertSame(
            'Join the values of o into a single value, separated by ";".',
            $this->rendered(['flatten' => ['o']]),
        );
    }


    public function testIgnoredEntities(): void
    {
        $this->assertSame(
            "Keep only the first value of mail wherever there are several.\n"
            . 'Assertions from "https://a.example" are left as they are.',
            $this->rendered(['firstValue' => ['mail'], 'ignoreEntities' => ['https://a.example']]),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['singleValued' => 'uid']));
        $this->assertNull($this->renderer()->render(['other' => ['a']]));
        $this->assertNull($this->renderer()->render(['class' => 'core:CardinalitySingle']));
    }
}
