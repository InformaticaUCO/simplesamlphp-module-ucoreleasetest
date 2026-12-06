<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\CardinalityRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class CardinalityRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new CardinalityRenderer();
    }


    public function testDescribesEachRangeAndMode(): void
    {
        $this->assertSame(
            "The number of values of mail must be between 1 and 3; otherwise the login is stopped with an error.\n"
            . 'The number of values of uid must be exactly 1; otherwise a warning is logged.' . "\n"
            . "The number of values of o must be at most 2; otherwise the login is stopped with an error.\n"
            . 'The number of values of cn must be at least 1; otherwise the login is stopped with an error.',
            $this->rendered([
                'mail' => [1, 3],
                'uid' => ['min' => 1, 'max' => 1, 'warn' => true],
                'o' => ['max' => 2],
                'cn' => ['min' => 1],
            ]),
        );
    }


    public function testIgnoredEntities(): void
    {
        $this->assertSame(
            "The number of values of mail must be at least 1; otherwise the login is stopped with an error.\n"
            . 'Assertions from "https://a.example", "https://b.example" are left as they are.',
            $this->rendered(['mail' => [1], '%ignoreEntities' => ['https://a.example', 'https://b.example']]),
        );
    }


    public function testPreconditionDoesNotHideTheRendering(): void
    {
        $this->assertSame(
            'The number of values of mail must be exactly 1; otherwise the login is stopped with an error.',
            $this->rendered(['mail' => [1, 1], '%precondition' => 'return true;']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['mail' => 'x']));
        $this->assertNull($this->renderer()->render(['mail' => ['min' => 2, 'max' => 1]]));
        $this->assertNull($this->renderer()->render(['mail' => [-1]]));
        $this->assertNull($this->renderer()->render(['class' => 'core:Cardinality']));
    }
}
