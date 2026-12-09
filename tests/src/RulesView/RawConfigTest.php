<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;

final class RawConfigTest extends TestCase
{
    public function testShowsNestedConfigurationOneValuePerLine(): void
    {
        $text = (new RawConfig())->render([
            'class' => 'core:AttributeAdd',
            '%replace',
            'eduPersonAffiliation' => ['member', 'student'],
            'enabled' => true,
            'limit' => 3,
            'nothing' => null,
            'empty' => [],
        ]);

        $this->assertSame(
            <<<'TEXT'
            class: "core:AttributeAdd"
            0: "%replace"
            eduPersonAffiliation:
              - "member"
              - "student"
            enabled: true
            limit: 3
            nothing: null
            empty: []
            TEXT,
            $text,
        );
    }


    public function testKeepsSlashesAndAccentsReadable(): void
    {
        $this->assertSame(
            'pattern: "/^José$/"',
            (new RawConfig())->render(['pattern' => '/^José$/']),
        );
    }


    /**
     * @return array<string, array{string}>
     */
    public static function secretKeys(): array
    {
        return [
            'password' => ['password'],
            'camel case password' => ['bindPassword'],
            'secret' => ['client_secret'],
            'dsn' => ['database.dsn'],
            'key' => ['privatekey'],
            'upper case' => ['API_KEY'],
            'token' => ['accessToken'],
            'passwd' => ['passwd'],
            'salt' => ['salt'],
            'camel case salt' => ['userIdSalt'],
            'passphrase' => ['passphrase'],
            'pepper' => ['pepper'],
        ];
    }


    #[DataProvider('secretKeys')]
    public function testMasksSecretsByKeyName(string $key): void
    {
        $text = (new RawConfig())->render(['nested' => [$key => 's3cr3t-value'], $key => ['s3cr3t-list']]);

        $this->assertStringNotContainsString('s3cr3t', $text);
        $this->assertStringContainsString($key . ': ' . RawConfig::MASK, $text);
    }


    #[DataProvider('secretKeys')]
    public function testMaskReplacesSecretValuesAndKeepsTheRest(string $key): void
    {
        $config = ['class' => 'core:AttributeAdd', $key => ['s3cr3t'], 'nested' => ['uid' => ['x'], $key => 's']];

        $this->assertSame(
            [
                'class' => 'core:AttributeAdd',
                $key => [RawConfig::MASK],
                'nested' => ['uid' => ['x'], $key => RawConfig::MASK],
            ],
            (new RawConfig())->mask($config),
        );
    }


    public function testMaskKeepsTheShapeAndNonStringValuesUnderSecretKeys(): void
    {
        $this->assertSame(
            ['sshPublicKey' => [0, 1, 'warn' => true, 'x' => [RawConfig::MASK], 'n' => null]],
            (new RawConfig())->mask(['sshPublicKey' => [0, 1, 'warn' => true, 'x' => ['s3cr3t'], 'n' => null]]),
        );
    }


    public function testMaskAddMasksMoreKeysInAnyCaseAndIgnoresEmptyOnes(): void
    {
        $raw = RawConfig::fromConfiguration(Configuration::loadFromArray(['mask.add' => ['ApiCode', '', 3]]));

        $this->assertSame(
            ['nested' => ['myapicode' => RawConfig::MASK], 'uid' => 'x'],
            $raw->mask(['nested' => ['myapicode' => 's3cr3t'], 'uid' => 'x']),
        );
        $this->assertSame('apiCode: ' . RawConfig::MASK, $raw->render(['apiCode' => ['s3cr3t']]));
    }


    public function testLeavesOtherKeysAlone(): void
    {
        $this->assertSame('identifyingAttribute: "uid"', (new RawConfig())->render(['identifyingAttribute' => 'uid']));
    }


    public function testDescribesValuesThatAreNotData(): void
    {
        $this->assertSame(
            'callback: (Closure)',
            (new RawConfig())->render(['callback' => static fn (): bool => true]),
        );
    }
}
