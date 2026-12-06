<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeAlterRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeAlterRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeAlterRenderer();
    }


    public function testReplacesTheMatchingPartOfEachValue(): void
    {
        $this->assertSame(
            'In each value of mail, replace the part that matches "/@old\.org$/" with "@new.org".',
            $this->rendered(['subject' => 'mail', 'pattern' => '/@old\.org$/', 'replacement' => '@new.org']),
        );
    }


    public function testReplaceFlagReplacesTheWholeValue(): void
    {
        $this->assertSame(
            'Replace each value of uid that matches "/^a/" with "x".',
            $this->rendered(['%replace', 'subject' => 'uid', 'pattern' => '/^a/', 'replacement' => 'x']),
        );
    }


    public function testReplaceFlagWithoutReplacementKeepsTheMatchedText(): void
    {
        $this->assertSame(
            'Replace each value of uid that matches "/^a/" with the matched text.',
            $this->rendered(['%replace', 'subject' => 'uid', 'pattern' => '/^a/']),
        );
    }


    public function testRemoveFlagDropsTheMatchingValues(): void
    {
        $this->assertSame(
            'Remove the values of memberOf that match "/^cn=old/".',
            $this->rendered(['%remove', 'subject' => 'memberOf', 'pattern' => '/^cn=old/']),
        );
    }


    public function testTargetReceivesTheResultReplacingItsValues(): void
    {
        $this->assertSame(
            "In each value of mail, replace the part that matches \"/a/\" with \"b\".\n"
            . 'The result goes to other, replacing its values.',
            $this->rendered(['subject' => 'mail', 'target' => 'other', 'pattern' => '/a/', 'replacement' => 'b']),
        );
    }


    public function testMergeFlagMergesTheResultIntoTheTarget(): void
    {
        $this->assertSame(
            "In each value of mail, replace the part that matches \"/a/\" with \"b\".\n"
            . 'The result is merged into other.',
            $this->rendered(
                ['%merge', 'subject' => 'mail', 'target' => 'other', 'pattern' => '/a/', 'replacement' => 'b'],
            ),
        );
    }


    public function testATargetEqualToTheSubjectAddsNothing(): void
    {
        $this->assertStringNotContainsString(
            'goes to',
            $this->rendered(['subject' => 'mail', 'target' => 'mail', 'pattern' => '/a/', 'replacement' => 'b']),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['pattern' => '/a/']));
        $this->assertNull($this->renderer()->render(['subject' => 'mail']));
    }
}
