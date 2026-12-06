<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;

final class RawConfigTest extends TestCase
{
    public function testShowsNestedConfigurationOneValuePerLine(): void
    {
        $text = RawConfig::render([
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
            RawConfig::render(['pattern' => '/^José$/']),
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
        ];
    }


    #[DataProvider('secretKeys')]
    public function testMasksSecretsByKeyName(string $key): void
    {
        $text = RawConfig::render(['nested' => [$key => 's3cr3t-value'], $key => ['s3cr3t-list']]);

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
            RawConfig::mask($config),
        );
    }


    public function testMaskKeepsTheShapeAndNonStringValuesUnderSecretKeys(): void
    {
        $this->assertSame(
            ['sshPublicKey' => [0, 1, 'warn' => true, 'x' => [RawConfig::MASK], 'n' => null]],
            RawConfig::mask(['sshPublicKey' => [0, 1, 'warn' => true, 'x' => ['s3cr3t'], 'n' => null]]),
        );
    }


    public function testLeavesOtherKeysAlone(): void
    {
        $this->assertSame('identifyingAttribute: "uid"', RawConfig::render(['identifyingAttribute' => 'uid']));
    }


    public function testDescribesValuesThatAreNotData(): void
    {
        $this->assertSame(
            'callback: (Closure)',
            RawConfig::render(['callback' => static fn (): bool => true]),
        );
    }
}
