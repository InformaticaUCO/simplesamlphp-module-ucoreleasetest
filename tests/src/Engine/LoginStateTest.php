<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\TestCase;
use SAML2\XML\saml\NameID;
use SimpleSAML\Configuration;
use SimpleSAML\Logger;
use SimpleSAML\Logger\LoggingHandlerInterface;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\core\Auth\Process\TargetedID;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\SilentLoggingHandler;

/**
 * Each state key a filter of SimpleSAMLphp's core or saml modules reads, through what that filter releases.
 */
final class LoginStateTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

    private const string SP = 'https://sp-identifiers.example.org/sp';

    private const array USER = ['uid' => ['student01']];


    private ?LoggingHandlerInterface $logger = null;


    protected function setUp(): void
    {
        // SQLPersistentNameID logs a warning when it may not create the NameID, printed to the output on PHP 8.3
        $this->logger = Logger::getLoggingHandler();
        Logger::setLoggingHandler(new SilentLoggingHandler());
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    protected function tearDown(): void
    {
        Logger::setLoggingHandler($this->logger);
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


    /**
     * @param array<string, mixed> $options
     */
    private function sqlPersistentNameId(array $options): ChainResult
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            // The default skip list leaves it out: it reads a store
            Configuration::loadFromArray(['skip' => []]),
        );

        return $engine->runFilter(self::SP, $options + [
            'class' => 'saml:SQLPersistentNameID',
            'identifyingAttribute' => 'uid',
            // Empty: no stored NameID for anybody
            'store' => ['database.dsn' => 'sqlite::memory:', 'database.username' => '', 'database.password' => ''],
        ], self::USER);
    }


    public function testSqlPersistentNameIdIsNotGeneratedForARequestWithoutANameIdFormat(): void
    {
        // A store it cannot open: it fails if it gets as far as looking the NameID up
        $store = [
            'database.dsn' => 'sqlite:/nonexistent/nameid.sqlite',
            'database.username' => '',
            'database.password' => '',
        ];

        $this->assertSame([], $this->sqlPersistentNameId(['store' => $store, 'alwaysCreate' => true])->errors);
    }


    public function testSqlPersistentNameIdIsNotCreatedForARequestThatDoesNotAllowIt(): void
    {
        $errors = $this->sqlPersistentNameId(['allowUnspecified' => true])->errors;

        $this->assertCount(1, $errors);
        $this->assertSame(FilterError::RUN, $errors[0]->stage);
    }


    public function testRequesterIdsReachTheStateAsSamlRequesterId(): void
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );
        $sp = 'https://sp-requester.example.org/sp';

        $this->assertArrayNotHasKey('proxied', $engine->run($sp, self::USER)->attributes);
        $other = $engine->run($sp, self::USER, ['https://other.example.edu/sp']);
        $this->assertArrayNotHasKey('proxied', $other->attributes);
        $this->assertSame(
            ['yes'],
            $engine->run($sp, self::USER, ['https://proxied.example.edu/sp'])->attributes['proxied'] ?? null,
        );
    }
}
