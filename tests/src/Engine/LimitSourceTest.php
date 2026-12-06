<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\core\Auth\Process\AttributeLimit;
use SimpleSAML\Module\ucoreleasetest\Engine\LimitSource;

final class LimitSourceTest extends TestCase
{
    private const array LIMIT = ['class' => 'core:AttributeLimit'];


    /**
     * @return array<string, array{array<mixed>, array<mixed>, array<mixed>|null}>
     */
    public static function noSource(): array
    {
        return [
            'another filter' => [['class' => 'core:AttributeAdd'], [], ['attributes' => ['uid']]],
            'its own list' => [self::LIMIT + ['uid', 'mail'], [], ['attributes' => ['uid']]],
            'its own list with values' => [self::LIMIT + ['eduPersonAffiliation' => ['student']], [], null],
            'its own list as default, no metadata list' => [self::LIMIT + ['default' => true, 'uid'], [], []],
        ];
    }


    /**
     * @param array<mixed> $filter
     * @param array<mixed> $idp
     * @param array<mixed>|null $sp
     */
    #[DataProvider('noSource')]
    public function testThereIsNoSourceWhenTheFilterListIsTheOneInForce(array $filter, array $idp, ?array $sp): void
    {
        $this->assertNull(LimitSource::of($filter, $idp, $sp));
    }


    public function testTheSpAttributesAreTheList(): void
    {
        $limit = LimitSource::of(
            self::LIMIT,
            ['attributes' => ['cn']],
            ['attributes' => ['uid', 'eduPersonAffiliation' => ['student', 'staff']]],
        );

        $this->assertNotNull($limit);
        $this->assertSame(LimitSource::SP, $limit->origin);
        $this->assertSame(['uid', 'eduPersonAffiliation: student, staff'], $limit->attributes);
    }


    public function testTheIdpAttributesAreTheListWhenTheSpHasNone(): void
    {
        $limit = LimitSource::of(
            ['class' => AttributeLimit::class],
            ['attributes' => ['cn'], 'attributesRegex' => ['/^eduPerson/']],
            [],
        );

        $this->assertNotNull($limit);
        $this->assertSame(LimitSource::IDP, $limit->origin);
        $this->assertSame(['cn', '/^eduPerson/ (regex)'], $limit->attributes);
    }


    public function testTheListCanComeFromTheSpAndTheIdpAtOnce(): void
    {
        $limit = LimitSource::of(self::LIMIT, ['attributes' => ['cn']], ['attributesRegex' => ['/^mail$/']]);

        $this->assertNotNull($limit);
        $this->assertSame(LimitSource::SP_AND_IDP, $limit->origin);
        $this->assertSame(['cn', '/^mail$/ (regex)'], $limit->attributes);
    }


    public function testTheMetadataListComesBeforeItsOwnAsDefault(): void
    {
        $limit = LimitSource::of(self::LIMIT + ['default' => true, 'uid'], [], ['attributes' => ['mail']]);

        $this->assertNotNull($limit);
        $this->assertSame(['mail'], $limit->attributes);
    }


    public function testWithoutAnyListItRemovesNothing(): void
    {
        $this->assertSame(LimitSource::NONE, LimitSource::of(self::LIMIT, [], [])?->origin);
    }


    public function testWithoutAnSpTheListDependsOnEachSp(): void
    {
        $limit = LimitSource::of(self::LIMIT, [], null);
        $asDefault = LimitSource::of(self::LIMIT + ['default' => true, 'uid'], [], null);

        $this->assertSame(LimitSource::EACH_SP, $limit?->origin);
        $this->assertFalse($limit->fallback);
        $this->assertSame(LimitSource::EACH_SP, $asDefault?->origin);
        $this->assertTrue($asDefault->fallback);
    }
}
