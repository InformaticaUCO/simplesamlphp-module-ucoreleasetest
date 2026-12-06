<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SAML2\XML\saml\NameID;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\core\Auth\Process\TargetedID;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;

/**
 * Each state key a filter of SimpleSAMLphp's core or saml modules reads, through what that filter releases.
 */
final class LoginStateTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP = 'https://sp-identifiers.example.org/sp';

    private const array USER = ['uid' => ['student01']];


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


    /**
     * @return array<string, mixed> What the SP whose chain builds identifiers from the state is sent
     */
    private function release(): array
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );

        return $engine->run(self::SP, self::USER)->attributes;
    }


    public function testTargetedIdHashesTheIdpAsSourceAndTheSpAsDestination(): void
    {
        $state = [
            'Attributes' => self::USER,
            // As the metadata handler returns them: TargetedID hashes the set too
            'Source' => ['metadata-set' => 'saml20-idp-hosted', 'entityid' => self::IDP],
            'Destination' => ['metadata-set' => 'saml20-sp-remote', 'entityid' => self::SP],
        ];
        $config = ['identifyingAttribute' => 'uid'];
        (new TargetedID($config, null))->process($state);

        $this->assertSame($state['Attributes']['eduPersonTargetedID'], $this->release()['eduPersonTargetedID']);
    }


    public function testPersistentNameIdIsQualifiedWithTheIdpMetadata(): void
    {
        $this->assertSame(self::IDP, $this->persistentNameId()->getNameQualifier());
    }


    public function testPersistentNameIdIsQualifiedWithTheSpMetadata(): void
    {
        $this->assertSame(self::SP, $this->persistentNameId()->getSPNameQualifier());
    }


    private function persistentNameId(): NameID
    {
        $released = $this->release()['persistentTargetedID'] ?? [];
        $this->assertIsArray($released);
        $this->assertInstanceOf(NameID::class, $released[0] ?? null);

        return $released[0];
    }
}
