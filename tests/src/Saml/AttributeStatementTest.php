<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Saml;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\Saml\AttributeStatement;

final class AttributeStatementTest extends TestCase
{
    private const string BASIC = 'urn:oasis:names:tc:SAML:2.0:attrname-format:basic';

    private const string URI = 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri';


    public function testTheNameFormatDefaultsToUri(): void
    {
        $statement = AttributeStatement::build([], [], ['uid' => ['a']]);

        $this->assertSame(self::URI, $statement->nameFormat);
    }


    public function testTheSpNameFormatBeatsTheIdpOne(): void
    {
        $statement = AttributeStatement::build(
            ['attributes.NameFormat' => self::URI],
            ['attributes.NameFormat' => self::BASIC],
            [],
        );

        $this->assertSame(self::BASIC, $statement->nameFormat);
    }


    public function testTheLegacyKeyIsReadAndTheSpOneStillBeatsTheIdpNewKey(): void
    {
        $this->assertSame(self::BASIC, $this->format([], ['AttributeNameFormat' => self::BASIC], []));
        $this->assertSame(self::BASIC, $this->format(['attributes.NameFormat' => self::BASIC], [], []));
        $this->assertSame(self::BASIC, $this->format(['AttributeNameFormat' => self::BASIC], [], []));
        $this->assertSame(self::URI, AttributeStatement::build(
            ['attributes.NameFormat' => self::BASIC],
            ['AttributeNameFormat' => self::URI],
            [],
        )->nameFormat);
    }


    public function testValuesAreEncodedWithTheSpEncodingOverridingTheIdpOne(): void
    {
        $statement = AttributeStatement::build(
            ['attributeencodings' => ['uid' => 'base64', 'mail' => 'base64']],
            ['attributeencodings' => ['mail' => 'string']],
            ['uid' => ['student01'], 'mail' => ['a@example.org'], 'sn' => ['Example']],
        );

        $this->assertSame(
            ['uid' => ['c3R1ZGVudDAx'], 'mail' => ['a@example.org'], 'sn' => ['Example']],
            $statement->attributes,
        );
        $this->assertSame(['uid' => 'base64', 'mail' => 'string', 'sn' => 'string'], $statement->encodings);
    }


    public function testRawValuesAreKeptAndMarkedRaw(): void
    {
        $statement = AttributeStatement::build([], ['attributeencodings' => ['x' => 'raw']], ['x' => ['<a/>']]);

        $this->assertSame(['x' => ['<a/>']], $statement->attributes);
        $this->assertSame(['x' => 'raw'], $statement->encodings);
    }


    public function testAnUnsupportedEncodingIsAnError(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid encoding for attribute 'uid'");

        AttributeStatement::build([], ['attributeencodings' => ['uid' => 'rot13']], ['uid' => ['a']]);
    }


    public function testNoAttributesAreSentWhenTheSpTurnsThemOff(): void
    {
        $statement = AttributeStatement::build([], ['simplesaml.attributes' => false], ['uid' => ['a']]);

        $this->assertFalse($statement->included);
        $this->assertSame([], $statement->attributes);
    }


    /**
     * @param array<mixed> $idp
     * @param array<mixed> $sp
     * @param array<string, list<string>> $attributes
     */
    private function format(array $idp, array $sp, array $attributes): string
    {
        return AttributeStatement::build($idp, $sp, $attributes)->nameFormat;
    }
}
