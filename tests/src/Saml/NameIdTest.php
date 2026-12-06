<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Saml;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry;
use SimpleSAML\Module\ucoreleasetest\Saml\NameId;

final class NameIdTest extends TestCase
{
    private const string TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';

    private const string PERSISTENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';

    private const string EMAIL = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';

    private const string SP = 'https://sp.example.org/sp';


    /**
     * @return array<string, array{array<mixed>, array<mixed>, string, string}>
     */
    public static function formats(): array
    {
        return [
            'the SP\'s' => [[], ['NameIDFormat' => self::PERSISTENT], self::PERSISTENT, NameId::FROM_SP],
            'the IdP\'s' => [['NameIDFormat' => self::PERSISTENT], [], self::PERSISTENT, NameId::FROM_IDP],
            'the SP\'s over the IdP\'s' => [
                ['NameIDFormat' => self::EMAIL],
                ['NameIDFormat' => [self::PERSISTENT, self::EMAIL]],
                self::PERSISTENT,
                NameId::FROM_SP,
            ],
            'transient by default' => [[], [], self::TRANSIENT, NameId::FROM_DEFAULT],
            'the IdP\'s when the SP lists none' => [
                ['NameIDFormat' => [self::EMAIL]],
                ['NameIDFormat' => []],
                self::EMAIL,
                NameId::FROM_IDP,
            ],
        ];
    }


    /**
     * @param array<mixed> $idp
     * @param array<mixed> $sp
     */
    #[DataProvider('formats')]
    public function testTheFormatComesFromTheSpElseTheIdpElseTransient(
        array $idp,
        array $sp,
        string $format,
        string $origin,
    ): void {
        $nameId = $this->decide($idp, $sp, $this->producing($format, 'the-value'));

        $this->assertSame($format, $nameId->format);
        $this->assertSame($format, $nameId->requested);
        $this->assertSame($origin, $nameId->origin);
        $this->assertSame('the-value', $nameId->value);
    }


    public function testAChainThatProducesTheFormatSendsItsValueAndNamesTheFilter(): void
    {
        $nameId = $this->decide([], ['NameIDFormat' => self::PERSISTENT], $this->producing(self::PERSISTENT, 'abc123'));

        $this->assertSame(self::PERSISTENT, $nameId->format);
        $this->assertSame('abc123', $nameId->value);
        $this->assertSame(72, $nameId->producer?->priority);
        $this->assertTrue($nameId->reproducible);
    }


    public function testAChainThatProducesAnotherFormatSendsARandomTransientValue(): void
    {
        $nameId = $this->decide([], ['NameIDFormat' => self::PERSISTENT], $this->producing(self::EMAIL, 'a@example.org'));

        $this->assertSame(self::TRANSIENT, $nameId->format);
        $this->assertSame(self::PERSISTENT, $nameId->requested);
        $this->assertSame(NameId::FROM_SP, $nameId->origin);
        $this->assertNotSame('a@example.org', $nameId->value);
        $this->assertMatchesRegularExpression('/^_[0-9a-f]{42}$/', $nameId->value);
        $this->assertNull($nameId->producer);
        $this->assertFalse($nameId->reproducible);
    }


    public function testAChainThatProducesNoNameIdSendsARandomTransientValue(): void
    {
        $nameId = $this->decide([], [], new ChainResult([], []));

        $this->assertSame(self::TRANSIENT, $nameId->format);
        $this->assertSame(NameId::FROM_DEFAULT, $nameId->origin);
        $this->assertMatchesRegularExpression('/^_[0-9a-f]{42}$/', $nameId->value);
        $this->assertNull($nameId->producer);
        $this->assertFalse($nameId->reproducible);
    }


    public function testATransientValueAFilterProducedIsSentButNotReproducible(): void
    {
        $nameId = $this->decide([], [], $this->producing(self::TRANSIENT, '_abc'));

        $this->assertSame('_abc', $nameId->value);
        $this->assertSame(72, $nameId->producer?->priority);
        $this->assertFalse($nameId->reproducible);
    }


    public function testAValueANonReproducibleStepProducedIsNotReproducible(): void
    {
        $entry = new FilterEntry(self::SP, 72, 'saml:PersistentNameID');
        $result = new ChainResult(
            [],
            [$entry],
            [new TraceEntry($entry, FilterStatus::Ran, [], unreproducible: 'Random.', nameIds: [self::PERSISTENT => 'abc'])],
            nameIds: [self::PERSISTENT => 'abc'],
        );

        $nameId = $this->decide([], ['NameIDFormat' => self::PERSISTENT], $result);

        $this->assertSame('abc', $nameId->value);
        $this->assertFalse($nameId->reproducible);
        $this->assertFalse(NameId::reproducible($result, self::PERSISTENT));
        $this->assertTrue(NameId::reproducible($this->producing(self::PERSISTENT, 'abc'), self::PERSISTENT));
        $this->assertFalse(NameId::reproducible($this->producing(self::TRANSIENT, '_abc'), self::TRANSIENT));
    }


    public function testTheLastFilterThatSetTheFormatIsTheProducer(): void
    {
        $first = new FilterEntry(self::SP, 60, 'saml:AttributeNameID');
        $second = new FilterEntry(self::SP, 70, 'saml:AttributeNameID');
        $result = new ChainResult(
            [],
            [$first, $second],
            [
                new TraceEntry($first, FilterStatus::Ran, [], nameIds: [self::EMAIL => 'a@example.org']),
                new TraceEntry($second, FilterStatus::Ran, [], nameIds: [self::EMAIL => 'b@example.org']),
            ],
            nameIds: [self::EMAIL => 'b@example.org'],
        );

        $nameId = $this->decide([], ['NameIDFormat' => self::EMAIL], $result);

        $this->assertSame('b@example.org', $nameId->value);
        $this->assertSame(70, $nameId->producer?->priority);
    }


    public function testADeniedLoginSendsNoNameId(): void
    {
        $entry = new FilterEntry(self::SP, 70, 'authorize:Authorize');
        $result = new ChainResult([], [$entry], [new TraceEntry($entry, FilterStatus::Denied, [])]);

        $this->assertNull(NameId::decide([], [], $result));
    }


    public function testAChainThatDidNotRunOrFailedSendsNoNameId(): void
    {
        $entry = new FilterEntry(self::SP, 70, 'core:PHP');
        $failed = new ChainResult([], [$entry], [new TraceEntry($entry, FilterStatus::Failed, [])]);

        $this->assertNull(NameId::decide([], [], new ChainResult([], [], chainRan: false)));
        $this->assertNull(NameId::decide([], [], $failed));
    }


    private function producing(string $format, string $value): ChainResult
    {
        $entry = new FilterEntry(self::SP, 72, 'saml:PersistentNameID');

        return new ChainResult(
            [],
            [$entry],
            [new TraceEntry($entry, FilterStatus::Ran, [], nameIds: [$format => $value])],
            nameIds: [$format => $value],
        );
    }


    /**
     * @param array<mixed> $idp
     * @param array<mixed> $sp
     */
    private function decide(array $idp, array $sp, ChainResult $result): NameId
    {
        $nameId = NameId::decide($idp, $sp, $result);
        $this->assertNotNull($nameId);

        return $nameId;
    }
}
