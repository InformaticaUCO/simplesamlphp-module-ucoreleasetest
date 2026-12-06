<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView\Renderer;

use PHPUnit\Framework\Attributes\DataProvider;
use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderer\AttributeConditionalAddRenderer;
use SimpleSAML\Test\Module\ucoreleasetest\RulesView\RendererTestCase;

final class AttributeConditionalAddRendererTest extends RendererTestCase
{
    protected function renderer(): FilterRenderer
    {
        return new AttributeConditionalAddRenderer();
    }


    public function testWithoutConditionsItAlwaysAdds(): void
    {
        $this->assertSame(
            'Always:'
            . "\n  Add \"x\" to a, keeping its existing values.",
            $this->rendered(['attributes' => ['a' => 'x']]),
        );
    }


    public function testConditionsMustAllHoldByDefault(): void
    {
        $this->assertSame(
            "If all of these hold:\n"
            . "  uid is one of \"alice\", \"bob\"\n"
            . "Then:\n"
            . '  Add "staff" to eduPersonEntitlement, keeping its existing values.',
            $this->rendered([
                'conditions' => ['attrValueIsAny' => ['uid' => ['alice', 'bob']]],
                'attributes' => ['eduPersonEntitlement' => ['staff']],
            ]),
        );
    }


    public function testAnyConditionFlagRequiresOnlyOne(): void
    {
        $text = $this->rendered([
            '%anycondition',
            'conditions' => ['attrExistsAll' => ['a', 'b'], 'attrExistsAny' => ['c', 'd']],
            'attributes' => ['x' => 'y'],
        ]);

        $this->assertStringStartsWith("If any of these holds:\n", $text);
    }


    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function conditions(): array
    {
        return [
            'attrExistsAny' => [
                ['attrExistsAny' => ['a', 'b']],
                'Any of the attributes a, b exists',
            ],
            'attrExistsAll' => [
                ['attrExistsAll' => ['a', 'b']],
                'All of the attributes a, b exist',
            ],
            'attrExistsRegexAny' => [
                ['attrExistsRegexAny' => ['/^a/', '/^b/']],
                'An attribute whose name matches any of "/^a/", "/^b/" exists',
            ],
            'attrExistsRegexAll' => [
                ['attrExistsRegexAll' => ['/^a/', '/^b/']],
                'For each of "/^a/", "/^b/", an attribute whose name matches it exists',
            ],
            'attrValueIsAny' => [
                ['attrValueIsAny' => ['uid' => ['alice']]],
                'uid is one of "alice"',
            ],
            'attrValueIsAll' => [
                ['attrValueIsAll' => ['memberOf' => ['a', 'b']]],
                'memberOf has all of the values "a", "b"',
            ],
            'attrValueIsRegexAny' => [
                ['attrValueIsRegexAny' => ['mail' => ['/@uco\.es$/']]],
                'mail has a value matching any of "/@uco\.es$/"',
            ],
            'attrValueIsRegexAll' => [
                ['attrValueIsRegexAll' => ['mail' => ['/@uco\.es$/']]],
                'every value of mail matches one of "/@uco\.es$/"',
            ],
        ];
    }


    /**
     * @param array<string, mixed> $conditions
     */
    #[DataProvider('conditions')]
    public function testDescribesEachCondition(array $conditions, string $expected): void
    {
        $text = $this->rendered(['conditions' => $conditions, 'attributes' => ['x' => 'y']]);

        $this->assertStringContainsString("\n  " . $expected . "\n", $text);
    }


    public function testSeveralAttributesInAValueConditionAreGrouped(): void
    {
        $text = $this->rendered([
            'conditions' => ['attrValueIsAny' => ['uid' => ['a'], 'mail' => ['b']]],
            'attributes' => ['x' => 'y'],
        ]);

        $this->assertStringContainsString(
            "  At least one of:\n    uid is one of \"a\"\n    mail is one of \"b\"\n",
            $text,
        );
    }


    public function testReplaceFlagOverwrites(): void
    {
        $this->assertStringContainsString(
            'Set x to "y", replacing its existing values.',
            $this->rendered(['%replace', 'attributes' => ['x' => 'y']]),
        );
    }


    public function testNodupeFlagAvoidsRepeatedValues(): void
    {
        $this->assertStringContainsString(
            'Add "y" to x, keeping its existing values without repeating any.',
            $this->rendered(['%nodupe', 'attributes' => ['x' => 'y']]),
        );
    }


    public function testUnreadableConfigurationHasNoRendering(): void
    {
        $this->assertNull($this->renderer()->render(['conditions' => ['attrExistsAny' => ['a']]]));
        $this->assertNull($this->renderer()->render(['attributes' => ['a' => 'x'], 'conditions' => ['bogus' => []]]));
    }
}
