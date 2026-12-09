<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use SimpleSAML\Configuration;

use function array_filter;
use function array_is_list;
use function array_map;
use function array_values;
use function get_debug_type;
use function implode;
use function is_array;
use function is_object;
use function is_string;
use function json_encode;
use function str_contains;
use function str_repeat;
use function strtolower;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * A filter's configuration as indented text, with secrets masked.
 */
final class RawConfig
{
    public const string MASK = '********';

    /** Masked when the key contains one of these, in any case */
    private const array SECRET_KEYS = [
        'password', 'passwd', 'secret', 'dsn', 'key', 'token', 'credential', 'salt', 'passphrase', 'pepper',
    ];


    /** @var list<string> */
    private array $keys;


    /**
     * @param list<string> $extraKeys Masked too, matched like SECRET_KEYS
     */
    public function __construct(array $extraKeys = [])
    {
        $this->keys = [...self::SECRET_KEYS, ...array_map(strtolower(...), $extraKeys)];
    }


    /**
     * 'mask.add' adds keys to SECRET_KEYS; an empty one would mask everything, so it is ignored.
     */
    public static function fromConfiguration(Configuration $config): self
    {
        $keys = array_filter(
            $config->getOptionalArray('mask.add', []),
            static fn (mixed $key): bool => is_string($key) && $key !== '',
        );

        return new self(array_values($keys));
    }


    /**
     * @param array<mixed> $config
     */
    public function render(array $config): string
    {
        return implode("\n", $this->lines($config, 0));
    }


    /**
     * The configuration with every string under a secret key, at any depth, replaced by MASK.
     *
     * The shape is kept: secret-looking keys are often attribute names whose renderers need the array.
     *
     * @param array<mixed> $config
     * @return array<mixed>
     */
    public function mask(array $config): array
    {
        return $this->maskBelow($config, false);
    }


    /**
     * @param array<mixed> $config
     * @return array<mixed>
     */
    private function maskBelow(array $config, bool $secret): array
    {
        foreach ($config as $key => $value) {
            $inSecret = $secret || (is_string($key) && $this->isSecret($key));
            if (is_array($value)) {
                $config[$key] = $this->maskBelow($value, $inSecret);
            } elseif ($inSecret && is_string($value)) {
                $config[$key] = self::MASK;
            }
        }

        return $config;
    }


    /**
     * @param array<mixed> $config
     * @return list<string>
     */
    private function lines(array $config, int $depth): array
    {
        $indent = str_repeat('  ', $depth);
        $list = array_is_list($config);
        $lines = [];
        foreach ($config as $key => $value) {
            $prefix = $indent . ($list ? '-' : $key . ':');
            if (is_string($key) && $this->isSecret($key)) {
                $lines[] = $prefix . ' ' . self::MASK;
            } elseif (is_array($value) && $value !== []) {
                $lines[] = $prefix;
                foreach ($this->lines($value, $depth + 1) as $line) {
                    $lines[] = $line;
                }
            } else {
                $lines[] = $prefix . ' ' . self::scalar($value);
            }
        }

        return $lines;
    }


    private function isSecret(string $key): bool
    {
        $key = strtolower($key);
        foreach ($this->keys as $secret) {
            if (str_contains($key, $secret)) {
                return true;
            }
        }

        return false;
    }


    private static function scalar(mixed $value): string
    {
        if (is_object($value)) {
            return '(' . get_debug_type($value) . ')';
        }

        return (string) json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );
    }
}
