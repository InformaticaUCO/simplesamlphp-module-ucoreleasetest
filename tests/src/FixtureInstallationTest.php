<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;

final class FixtureInstallationTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../fixtures/installation';


    protected function setUp(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
    }


    protected function tearDown(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
    }


    public function testTheFixtureInstallationHostsAnIdpAndFourSps(): void
    {
        $handler = MetaDataStorageHandler::getMetadataHandler();

        $this->assertSame(
            ['https://idp.example.org/saml2/idp/metadata.php'],
            array_keys($handler->getList('saml20-idp-hosted')),
        );
        $this->assertSame(
            [
                'https://sp-one.example.org/sp',
                'https://sp-two.example.org/sp',
                'https://sp-three.example.org/sp',
                'https://sp-four.example.org/sp',
            ],
            array_keys($handler->getList('saml20-sp-remote')),
        );
    }


    public function testTheFixtureConfigurationDeclaresAnAuthprocChain(): void
    {
        $authproc = Configuration::getInstance()->getOptionalArray('authproc.idp', []);

        $this->assertNotEmpty($authproc);
    }
}
