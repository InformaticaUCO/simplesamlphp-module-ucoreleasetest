<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeCheck;
use SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeOutcome;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;

use function array_map;

final class ChainAuthorizeTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string SP_AUTHORIZE = 'https://sp-authorize.example.org/sp';

    private const string SP_DENY = 'https://sp-authorize-deny.example.org/sp';


    protected function setUp(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    protected function tearDown(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    public function testAUserNoRuleMatchesIsDeniedWithoutRedirectingAndTheChainStopsThere(): void
    {
        $this->expectOutputString('');
        $result = $this->simulate(self::SP_AUTHORIZE, ['uid' => ['student01']]);

        $check = $this->onlyCheck($result);
        $this->assertSame(AuthorizeOutcome::Denied, $check->outcome);
        $this->assertSame(['eduPersonAffiliation'], $check->failedAttributes);
        $last = $result->trace[count($result->trace) - 1];
        $this->assertEquals(new FilterEntry(self::SP_AUTHORIZE, 70, 'authorize:Authorize'), $last->filter);
        $this->assertSame(FilterStatus::Denied, $last->status);
        $this->assertTrue($result->denied());
        $this->assertSame([], $result->errors);
        $this->assertSame([], $result->attributes);
    }


    public function testAUserARuleMatchesIsAllowedAndTheChainGoesOn(): void
    {
        $result = $this->simulate(self::SP_AUTHORIZE, ['uid' => ['staff01'], 'eduPersonAffiliation' => ['staff']]);

        $check = $this->onlyCheck($result);
        $this->assertSame(AuthorizeOutcome::Allowed, $check->outcome);
        $this->assertSame([], $check->failedAttributes);
        $this->assertSame(['yes'], $result->attributes['afterAuthorize']);
        $this->assertFalse($result->denied());
    }


    public function testTheRulesAreThoseTheFilterBuiltFromItsConfiguration(): void
    {
        $check = $this->onlyCheck($this->simulate(self::SP_AUTHORIZE, ['uid' => ['student01']]));

        $this->assertEquals(new FilterEntry(self::SP_AUTHORIZE, 70, 'authorize:Authorize'), $check->filter);
        $this->assertSame(['eduPersonAffiliation' => ['/^staff$/', '/^faculty$/']], $check->rules);
        $this->assertFalse($check->deny);
        $this->assertTrue($check->regex);
    }


    public function testInDenyModeTheUserIsDeniedByTheRuleThatMatched(): void
    {
        $result = $this->simulate(self::SP_DENY, ['uid' => ['alum01'], 'eduPersonAffiliation' => ['alum']]);

        $check = $this->onlyCheck($result);
        $this->assertTrue($check->deny);
        $this->assertFalse($check->regex);
        $this->assertSame(AuthorizeOutcome::Denied, $check->outcome);
        $this->assertSame(['eduPersonAffiliation'], $check->failedAttributes);
    }


    public function testARuleLimitedToSomeSpsListsThem(): void
    {
        $check = $this->onlyCheck($this->simulate(self::SP_DENY, ['uid' => ['student01']]));

        $this->assertSame(['banned'], $check->rules['eduPersonEntitlement']);
        $this->assertSame(['eduPersonEntitlement' => [self::SP_DENY]], $check->spEntityIds);
    }


    public function testInDenyModeAUserNoRuleMatchesIsAllowed(): void
    {
        $result = $this->simulate(self::SP_DENY, ['uid' => ['student01']]);

        $this->assertSame(AuthorizeOutcome::Allowed, $this->onlyCheck($result)->outcome);
    }


    public function testASingleAuthorizeFilterTestedAloneDeniesWithoutRedirecting(): void
    {
        $this->expectOutputString('');
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );

        $result = $engine->runFilter(
            'https://sp-one.example.org/sp',
            ['class' => 'authorize:Authorize', 'eduPersonAffiliation' => ['/^staff$/']],
            ['uid' => ['student01']],
        );

        $this->assertSame(AuthorizeOutcome::Denied, $this->onlyCheck($result)->outcome);
        $this->assertSame(FilterStatus::Denied, $result->trace[0]->status);
    }


    public function testAChainWithoutAuthorizeHasNoChecks(): void
    {
        $this->assertSame([], $this->simulate('https://sp-one.example.org/sp', ['uid' => ['student01']])->authorizations);
    }


    /**
     * @param array<string, list<string>> $attributes
     */
    private function simulate(string $sp, array $attributes): ChainResult
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );

        return $engine->run($sp, $attributes);
    }


    private function onlyCheck(ChainResult $result): AuthorizeCheck
    {
        $this->assertSame(
            ['authorize:Authorize'],
            array_map(static fn (AuthorizeCheck $c): string => $c->filter->class, $result->authorizations),
        );

        return $result->authorizations[0];
    }
}
