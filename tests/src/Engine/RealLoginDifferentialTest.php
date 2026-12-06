<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Engine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Logger;
use SimpleSAML\Logger\LoggingHandlerInterface;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Saml\NameId;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RandomLoginToken;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RealLogin;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\SilentLoggingHandler;

use function array_keys;
use function array_values;
use function implode;
use function ksort;
use function print_r;
use function putenv;
use function sprintf;

/**
 * The engine against a login through SimpleSAMLphp's own IdP and processing chain, for every SP of the fixture
 * installation and every fixture user.
 */
final class RealLoginDifferentialTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const array USERS = [
        'student' => [
            'uid' => ['student01'],
            'mail' => ['student01@example.org'],
            'givenName' => ['Ana'],
            'sn' => ['Example'],
            'eduPersonAffiliation' => ['student'],
        ],
        'staff' => [
            'uid' => ['staff01'],
            'mail' => ['staff01@example.org'],
            'eduPersonAffiliation' => ['staff'],
            'eduPersonEntitlement' => ['banned'],
        ],
        'alum' => [
            'uid' => ['alum01'],
            'mail' => ['alum01@example.org'],
            'givenName' => ['Luis'],
            'eduPersonAffiliation' => ['alum'],
        ],
        'no uid' => [
            'mail' => ['guest@example.org'],
        ],
    ];


    private ?LoggingHandlerInterface $logger = null;


    protected function setUp(): void
    {
        self::useInstallation();
        // A user without uid makes the identifier filters log a warning, printed to the output on PHP 8.3
        $this->logger = Logger::getLoggingHandler();
        Logger::setLoggingHandler(new SilentLoggingHandler());
    }


    protected function tearDown(): void
    {
        Logger::setLoggingHandler($this->logger);
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    private static function useInstallation(): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    /**
     * @return iterable<string, array{string, string}>
     */
    public static function logins(): iterable
    {
        self::useInstallation();
        $sps = array_keys(MetaDataStorageHandler::getMetadataHandler()->getList('saml20-sp-remote'));
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        foreach ($sps as $sp) {
            foreach (array_keys(self::USERS) as $user) {
                yield sprintf('%s as %s', $sp, $user) => [(string) $sp, $user];
            }
        }
    }


    #[DataProvider('logins')]
    public function testTheEngineReleasesWhatARealLoginReleases(string $spEntityId, string $user): void
    {
        $attributes = self::USERS[$user];
        $real = RealLogin::as($spEntityId, $attributes);
        $simulated = (new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([
                'nonreproducible.add' => [RandomLoginToken::class => 'A random value per login.'],
            ]),
        ))->run($spEntityId, $attributes);

        $outcome = match (true) {
            !$simulated->chainRan || $this->filterFailed($simulated) => RealLogin::FAILED,
            $simulated->denied() => RealLogin::DENIED,
            default => RealLogin::RELEASED,
        };
        $this->assertSame(
            $real->outcome,
            $outcome,
            sprintf(
                'For %s as %s, a real login is %s and the simulation is %s. %s',
                $spEntityId,
                $user,
                $real->outcome,
                $outcome,
                $real->error,
            ),
        );
        if ($outcome !== RealLogin::RELEASED) {
            return;
        }

        $this->assertSameNameId($spEntityId, $user, $real, $simulated);

        $expected = $real->attributes;
        $actual = $simulated->attributes;
        ksort($expected);
        ksort($actual);
        $examples = [];
        foreach ($simulated->sentDiff($attributes)->attributes as $row) {
            if ($row->example !== null) {
                $examples[$row->name] = true;
            }
        }
        $differences = [];
        foreach (array_keys($expected + $actual) as $name) {
            if (isset($examples[$name])) {
                // Not comparable: the value is random, but both logins must release the attribute
                $this->assertSame(isset($expected[$name]), isset($actual[$name]), "$name is released by only one");
                continue;
            }
            $want = isset($expected[$name]) ? array_values((array) $expected[$name]) : null;
            $got = isset($actual[$name]) ? array_values((array) $actual[$name]) : null;
            if ($want != $got) {
                $differences[] = sprintf(
                    "%s: a real login releases %s and the simulation %s",
                    $name,
                    print_r($want, true),
                    print_r($got, true),
                );
            }
        }
        $this->assertCount(
            0,
            $differences,
            sprintf("For %s as %s:\n%s", $spEntityId, $user, implode("\n", $differences)),
        );
    }


    private function assertSameNameId(string $spEntityId, string $user, RealLogin $real, ChainResult $simulated): void
    {
        $engine = new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::loadFromArray([]),
        );
        [$idpMetadata, $spMetadata] = $engine->metadataFor($spEntityId);
        $nameId = NameId::decide($idpMetadata, $spMetadata, $simulated);

        $this->assertNotNull($nameId, "For $spEntityId as $user, the simulation sends no NameID");
        $this->assertSame(
            $real->nameIdFormat,
            $nameId->format,
            "For $spEntityId as $user, the NameID format differs (real login, simulation)",
        );
        if ($nameId->reproducible) {
            $this->assertSame(
                $real->nameIdValue,
                $nameId->value,
                "For $spEntityId as $user, the NameID value differs (real login, simulation)",
            );
        }
    }


    /**
     * A name error is a warning about the configuration: the chain still runs as SimpleSAMLphp runs it.
     */
    private function filterFailed(ChainResult $result): bool
    {
        foreach ($result->errors as $error) {
            if ($error->stage !== FilterError::NAME) {
                return true;
            }
        }

        return false;
    }
}
