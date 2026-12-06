<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;
use function json_decode;
use function trim;

/**
 * Reads a filter configuration pasted as JSON or YAML. Data only: no PHP object, constant or code is built.
 */
final class FilterConfigParser
{
    /**
     * @return array<mixed>|null The filter's configuration, or null when it is neither JSON nor YAML
     */
    public static function parse(string $text): ?array
    {
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        try {
            $parsed = Yaml::parse(trim($text));
        } catch (ParseException) {
            return null;
        }

        return is_array($parsed) ? $parsed : null;
    }


    /**
     * @param array<mixed> $config
     */
    public static function hasClass(array $config): bool
    {
        return is_string($config['class'] ?? null) && $config['class'] !== '';
    }
}
