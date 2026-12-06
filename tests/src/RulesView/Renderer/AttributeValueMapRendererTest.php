<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeValueMapRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeValueMapRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeValueMapRenderer();
    }


    /**
     * @return array<mixed>
     */
    private static function config(string ...$flags): array
    {
        return [
            ...$flags,
            'sourceattribute' => 'memberOf',
            'targetattribute' => 'eduPersonAffiliation',
            'values' => [
                'staff' => ['cn=staff', 'cn=pas'],
                'student' => 'cn=students',
            ],
        ];
    }


    public function testMapsSourceValuesToTargetValuesAndDropsTheSource(): void
    {
        $this->assertSame(
            "Map the values of memberOf to eduPersonAffiliation:\n"
            . "  \"staff\" if memberOf has any of the values \"cn=staff\", \"cn=pas\"\n"
            . "  \"student\" if memberOf has any of the values \"cn=students\"\n"
            . "The values are added to those eduPersonAffiliation already has.\n"
            . 'memberOf is removed.',
            $this->rendered(self::config()),
        );
    }


    public function testRegexFlagMatchesByPattern(): void
    {
        $this->assertStringContainsString(
            '"staff" if memberOf has a value matching any of "cn=staff", "cn=pas"',
            $this->rendered(self::config('%regex')),
        );
    }


    public function testReplaceFlagOverwritesTheTarget(): void
    {
        $this->assertStringContainsString(
            'The values replace those eduPersonAffiliation already has.',
            $this->rendered(self::config('%replace')),
        );
    }


    public function testKeepFlagKeepsTheSource(): void
    {
        $this->assertStringContainsString('memberOf is kept.', $this->rendered(self::config('%keep')));
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['sourceattribute' => 'a', 'values' => []]));
        $this->assertNull($this->renderer()->render(['sourceattribute' => 'a', 'targetattribute' => 'b']));
    }
}
