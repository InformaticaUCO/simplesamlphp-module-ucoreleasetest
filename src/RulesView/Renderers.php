<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use SimpleSAML\Module\ucoreleasetest\Engine\FilterClass;

use function array_key_exists;

/**
 * The plain-language renderers, keyed by filter class.
 */
final class Renderers
{
    private const string CORE = 'SimpleSAML\\Module\\core\\Auth\\Process\\';

    /** @var array<string, class-string<\SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer>> */
    private const array BY_CLASS = [
        self::CORE . 'AttributeAdd' => Renderer\AttributeAddRenderer::class,
        self::CORE . 'AttributeAlter' => Renderer\AttributeAlterRenderer::class,
        self::CORE . 'AttributeConditionalAdd' => Renderer\AttributeConditionalAddRenderer::class,
        self::CORE . 'AttributeCopy' => Renderer\AttributeCopyRenderer::class,
        self::CORE . 'AttributeLimit' => Renderer\AttributeLimitRenderer::class,
        self::CORE . 'AttributeMap' => Renderer\AttributeMapRenderer::class,
        self::CORE . 'AttributeValueMap' => Renderer\AttributeValueMapRenderer::class,
        self::CORE . 'Cardinality' => Renderer\CardinalityRenderer::class,
        self::CORE . 'CardinalitySingle' => Renderer\CardinalitySingleRenderer::class,
        self::CORE . 'GenerateGroups' => Renderer\GenerateGroupsRenderer::class,
        self::CORE . 'PHP' => Renderer\PHPRenderer::class,
        self::CORE . 'ScopeAttribute' => Renderer\ScopeAttributeRenderer::class,
        self::CORE . 'ScopeFromAttribute' => Renderer\ScopeFromAttributeRenderer::class,
        self::CORE . 'TargetedID' => Renderer\TargetedIDRenderer::class,
    ];


    public static function supports(string $class): bool
    {
        return array_key_exists(FilterClass::canonical($class), self::BY_CLASS);
    }


    /**
     * Null without a renderer or for an unreadable configuration: the raw configuration is the fallback.
     *
     * @param array<mixed> $config
     * @return list<\SimpleSAML\Module\ucoreleasetest\RulesView\Sentence>|null
     */
    public static function render(string $class, array $config): ?array
    {
        $renderer = self::BY_CLASS[FilterClass::canonical($class)] ?? null;

        return $renderer === null ? null : (new $renderer())->render($config);
    }
}
