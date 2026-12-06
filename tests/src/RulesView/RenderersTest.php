<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderers;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;

use function array_diff;
use function array_map;
use function array_unique;
use function array_values;
use function file_get_contents;
use function implode;
use function preg_match_all;
use function stripcslashes;

final class RenderersTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function supported(): array
    {
        $classes = [];
        foreach (
            [
                'AttributeAdd',
                'AttributeAlter',
                'AttributeConditionalAdd',
                'AttributeCopy',
                'AttributeMap',
                'AttributeValueMap',
                'ScopeAttribute',
                'AttributeLimit',
                'Cardinality',
                'CardinalitySingle',
                'GenerateGroups',
                'PHP',
                'ScopeFromAttribute',
                'TargetedID',
            ] as $name
        ) {
            $classes['core:' . $name] = ['core:' . $name];
            $classes['::class of ' . $name] = ['SimpleSAML\\Module\\core\\Auth\\Process\\' . $name];
        }

        return $classes;
    }


    #[DataProvider('supported')]
    public function testEverySupportedClassHasARenderer(string $class): void
    {
        $this->assertTrue(Renderers::supports($class));
    }


    public function testOtherFiltersHaveNone(): void
    {
        $this->assertFalse(Renderers::supports('core:AttributeDump'));
        $this->assertNull(Renderers::render('core:AttributeDump', ['attributes' => ['uid']]));
    }


    public function testRendersThroughTheClassRenderer(): void
    {
        $sentences = Renderers::render('core:AttributeAdd', ['class' => 'core:AttributeAdd', 'a' => 'x']);

        $this->assertNotNull($sentences);
        $this->assertSame('Add "x" to a, keeping its existing values.', $sentences[0]->plain());
    }


    /**
     * @return array<string, array{string, array<mixed>, string}>
     */
    public static function secretLookingAttributes(): array
    {
        return [
            'cardinality' => ['Cardinality', ['mail' => [1, 1], 'sshPublicKey' => [0, 1]], 'sshPublicKey'],
            'limit' => ['AttributeLimit', ['uid', 'mail', 'sshPublicKey' => ['ssh-ed25519 AAAA']], 'uid'],
            'conditional add' => ['AttributeConditionalAdd', [
                'conditions' => ['attrValueIsAny' => ['publicKeyType' => ['rsa']]],
                'attributes' => ['eduPersonEntitlement' => ['x']],
            ], 'publicKeyType'],
        ];
    }


    /**
     * @param array<mixed> $config
     */
    #[DataProvider('secretLookingAttributes')]
    public function testMaskedConfigKeepsTheSentenceOfSecretLookingAttributes(
        string $class,
        array $config,
        string $expected,
    ): void {
        $sentences = Renderers::render('core:' . $class, RawConfig::mask(['class' => 'core:' . $class, ...$config]));
        $this->assertNotNull($sentences);

        $text = implode("\n", array_map(static fn (Sentence $sentence): string => $sentence->plain(), $sentences));
        $this->assertStringContainsString($expected, $text);
        $this->assertStringNotContainsString('ssh-ed25519', $text);
        $this->assertStringNotContainsString('rsa', $text);
        if ($class !== 'Cardinality') {
            $this->assertStringContainsString('"' . RawConfig::MASK . '"', $text);
        }
    }


    public function testAMalformedConfigurationFallsBackToRaw(): void
    {
        $this->assertNull(Renderers::render('core:ScopeAttribute', ['scopeAttribute' => ['not', 'a string']]));
    }


    /**
     * @return array<string, array{string, array<mixed>}>
     */
    public static function everyOption(): array
    {
        $conditions = [
            'attrExistsAny' => ['a'],
            'attrExistsAll' => ['a'],
            'attrExistsRegexAny' => ['/a/'],
            'attrExistsRegexAll' => ['/a/'],
            'attrValueIsAny' => ['a' => ['x'], 'b' => ['y']],
            'attrValueIsAll' => ['a' => ['x'], 'b' => ['y']],
            'attrValueIsRegexAny' => ['a' => ['/x/'], 'b' => ['/y/']],
            'attrValueIsRegexAll' => ['a' => ['/x/'], 'b' => ['/y/']],
        ];
        $alter = ['subject' => 's', 'pattern' => 'p', 'replacement' => 'r'];
        $valueMap = ['sourceattribute' => 's', 'targetattribute' => 't', 'values' => ['v' => 'm']];
        $scope = ['scopeAttribute' => 'a', 'sourceAttribute' => 'b', 'targetAttribute' => 'c'];
        $conditional = ['conditions' => $conditions, 'attributes' => ['a' => 'x']];

        return [
            'add' => ['AttributeAdd', ['a' => 'x']],
            'add replace' => ['AttributeAdd', ['%replace', 'a' => 'x']],
            'alter' => ['AttributeAlter', $alter],
            'alter replace' => ['AttributeAlter', ['%replace', ...$alter]],
            'alter replace whole' => ['AttributeAlter', ['%replace', 'subject' => 's', 'pattern' => 'p']],
            'alter remove' => ['AttributeAlter', ['%remove', 'subject' => 's', 'pattern' => 'p']],
            'alter target' => ['AttributeAlter', [...$alter, 'target' => 't']],
            'alter merge' => ['AttributeAlter', ['%merge', ...$alter, 'target' => 't']],
            'conditional always' => ['AttributeConditionalAdd', ['attributes' => ['a' => 'x']]],
            'conditional' => ['AttributeConditionalAdd', $conditional],
            'conditional any' => ['AttributeConditionalAdd', ['%anycondition', ...$conditional]],
            'conditional replace' => ['AttributeConditionalAdd', ['%replace', 'attributes' => ['a' => 'x']]],
            'conditional nodupe' => ['AttributeConditionalAdd', ['%nodupe', 'attributes' => ['a' => 'x']]],
            'copy one' => ['AttributeCopy', ['a' => 'b']],
            'copy many' => ['AttributeCopy', ['a' => ['b', 'c']]],
            'map' => ['AttributeMap', ['a' => 'b', 'file']],
            'map duplicate' => ['AttributeMap', ['%duplicate', 'a' => 'b']],
            'value map' => ['AttributeValueMap', $valueMap],
            'value map regex' => ['AttributeValueMap', ['%regex', '%replace', '%keep', ...$valueMap]],
            'scope' => ['ScopeAttribute', $scope],
            'scope only if empty' => ['ScopeAttribute', [...$scope, 'onlyIfEmpty' => true]],
            'limit' => ['AttributeLimit', [
                'a',
                'b' => ['x'],
                'c' => ['regex' => true, '/x/'],
                'd' => ['ignoreCase' => true, 'x'],
                '/e/' => ['nameIsRegex' => true],
            ]],
            'limit none' => ['AttributeLimit', []],
            'limit default' => ['AttributeLimit', ['default' => true, 'a']],
            'cardinality' => ['Cardinality', [
                'a' => [1, 2],
                'b' => [2, 2],
                'c' => [1],
                'd' => ['max' => 1],
                'e' => ['min' => 1, 'warn' => true],
                'f' => ['max' => 1, 'warn' => true],
                'g' => [1, 2, 'warn' => true],
                'h' => [2, 2, 'warn' => true],
                '%ignoreEntities' => ['x'],
            ]],
            'cardinality single' => ['CardinalitySingle', [
                'singleValued' => ['a'],
                'firstValue' => ['b'],
                'flatten' => ['c'],
                'ignoreEntities' => ['x'],
            ]],
            'groups' => ['GenerateGroups', ['a']],
            'groups default' => ['GenerateGroups', []],
            'scope from attribute' => ['ScopeFromAttribute', ['sourceAttribute' => 'a', 'targetAttribute' => 'b']],
            'targeted id' => ['TargetedID', ['identifyingAttribute' => 'a']],
            'targeted id name id' => ['TargetedID', ['identifyingAttribute' => 'a', 'nameId' => true]],
            'php' => ['PHP', ['code' => 'x']],
        ];
    }


    /**
     * @param array<mixed> $config
     */
    #[DataProvider('everyOption')]
    public function testEveryMessageIsInBothCatalogues(string $class, array $config): void
    {
        $sentences = Renderers::render('core:' . $class, $config);
        $this->assertNotNull($sentences);

        $messages = [];
        $collect = static function (Sentence $sentence) use (&$collect, &$messages): void {
            $messages[] = $sentence->message;
            array_map($collect, $sentence->children);
        };
        array_map($collect, $sentences);

        foreach (['en', 'es'] as $language) {
            $po = (string) file_get_contents(
                __DIR__ . '/../../../locales/' . $language . '/LC_MESSAGES/ucoreleasetest.po',
            );
            preg_match_all('/^msgid "(.+)"\nmsgstr "(.+)"$/m', $po, $found);
            $catalogue = array_map(stripcslashes(...), $found[1]);

            $this->assertSame([], array_values(array_diff(array_unique($messages), $catalogue)), $language);
        }
    }
}
