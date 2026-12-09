<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use LogicException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function array_filter;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function basename;
use function file_exists;
use function file_get_contents;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_object;
use function is_string;
use function json_decode;
use function json_encode;
use function preg_match;
use function rawurldecode;
use function rtrim;
use function sort;
use function sprintf;
use function strlen;
use function substr;

/**
 * Reads release cases from a YAML file, or from every `.yaml` and `.yml` file under a directory.
 *
 * ```yaml
 * users:
 *   <key>: {<name>: [<value>, ...]}
 * cases:
 *   <case name>:
 *     description: <what it checks>
 *     sp: <SP entity ID>
 *     requesterId: [<entity ID>, ...]
 *     user: <key in users>        # or: attributes: {<name>: [<value>, ...]}
 *     expected: {<name>: [<value>, ...]}
 *     absent: [<name>, ...]
 *     mode: exact | subset
 *     ordered: true | false
 *     nameId: {format: <NameID format>, value: <NameID value, not with the transient format>}
 * ```
 *
 * Each file is validated against `schema/release-cases.schema.json`.
 */
final class CaseFile
{
    private const string SCHEMA = __DIR__ . '/../../schema/release-cases.schema.json';


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> Files in name order, cases in file order
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException
     */
    public static function casesIn(string $path): array
    {
        $cases = [];
        foreach (self::filesIn($path) as [$file, $full]) {
            $cases = [...$cases, ...self::load($full, $file)];
        }

        return $cases;
    }


    /**
     * The shared user fixtures of every file, keyed `<file>: <user>`, in file order.
     *
     * @return array<string, array<string, list<mixed>>>
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException
     */
    public static function usersIn(string $path): array
    {
        $users = [];
        foreach (self::filesIn($path) as [$file, $full]) {
            foreach (self::map(self::read($full, $file)['users'] ?? []) as $key => $attributes) {
                $users[$file . ': ' . $key] = self::attributes($attributes);
            }
        }

        return $users;
    }


    /**
     * @return list<array{string, string}> Display name and full path, in name order
     */
    private static function filesIn(string $path): array
    {
        if (!file_exists($path)) {
            throw new CaseFileException(sprintf("The cases path '%s' does not exist.", $path));
        }
        if (!is_dir($path)) {
            return [[basename($path), $path]];
        }

        $path = rtrim($path, '/');
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['yaml', 'yml'], true)) {
                $files[] = substr($file->getPathname(), strlen($path) + 1);
            }
        }
        sort($files);

        return array_map(static fn (string $file): array => [$file, "$path/$file"], $files);
    }


    /**
     * @return array<array-key, mixed>
     */
    private static function read(string $path, string $file): array
    {
        try {
            $parsed = Yaml::parse((string) file_get_contents($path), Yaml::PARSE_OBJECT_FOR_MAP);
        } catch (ParseException $e) {
            throw new CaseFileException(sprintf('%s: %s', $file, $e->getMessage()), 0, $e);
        }
        self::validate($file, $parsed);

        return self::map(json_decode((string) json_encode($parsed), true));
    }


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase>
     */
    private static function load(string $path, string $file): array
    {
        $data = self::read($path, $file);
        $users = self::map($data['users'] ?? []);

        $cases = [];
        foreach (self::map($data['cases'] ?? []) as $name => $raw) {
            $name = (string) $name;
            $case = self::map($raw);
            $user = $case['user'] ?? null;
            if (array_key_exists('user', $case) === array_key_exists('attributes', $case)) {
                throw new CaseFileException(sprintf(
                    "%s: case '%s' at /cases/%s: needs exactly one of 'user' and 'attributes'.",
                    $file,
                    $name,
                    $name,
                ));
            }
            if ($user !== null && (!is_string($user) || !array_key_exists($user, $users))) {
                throw new CaseFileException(sprintf(
                    "%s: case '%s' at /cases/%s/user: '%s' is not in 'users'.",
                    $file,
                    $name,
                    $name,
                    is_string($user) ? $user : '',
                ));
            }

            $expected = self::attributes($case['expected'] ?? []);
            $absent = array_values(array_filter(self::map($case['absent'] ?? []), is_string(...)));
            $both = array_values(array_intersect($absent, array_keys($expected)));
            if ($both !== []) {
                throw new CaseFileException(sprintf(
                    "%s: case '%s' at /cases/%s/absent: '%s' is also in 'expected'.",
                    $file,
                    $name,
                    $name,
                    implode("', '", $both),
                ));
            }

            $description = $case['description'] ?? null;
            $nameId = self::map($case['nameId'] ?? []);
            $nameIdFormat = $nameId['format'] ?? null;
            $nameIdValue = $nameId['value'] ?? null;
            $cases[] = new ReleaseCase(
                $file,
                $name,
                is_string($case['sp'] ?? null) ? $case['sp'] : '',
                self::attributes(is_string($user) ? $users[$user] : ($case['attributes'] ?? [])),
                $expected,
                $absent,
                ($case['mode'] ?? 'exact') === 'subset',
                ($case['ordered'] ?? false) === true,
                is_string($description) ? $description : null,
                $path,
                is_string($nameIdFormat) ? $nameIdFormat : null,
                is_string($nameIdValue) ? $nameIdValue : null,
                array_values(array_filter(self::map($case['requesterId'] ?? []), is_string(...))),
            );
        }

        return $cases;
    }


    private static function validate(string $file, mixed $parsed): void
    {
        $schema = json_decode((string) file_get_contents(self::SCHEMA));
        if (!is_object($schema)) {
            throw new LogicException(sprintf("The schema '%s' is not a JSON object.", self::SCHEMA));
        }
        $error = (new Validator(max_errors: 20))->validate($parsed, $schema)->error();
        if ($error === null) {
            return;
        }

        $lines = [];
        foreach ((new ErrorFormatter())->format($error, false) as $path => $messages) {
            $case = '';
            if (preg_match('#^/cases/([^/]+)#', $path, $match) === 1) {
                $case = " case '" . rawurldecode($match[1]) . "'";
            }
            foreach ((array) $messages as $message) {
                $lines[] = sprintf('%s:%s at %s: %s', $file, $case, $path, $message);
            }
        }

        throw new CaseFileException(implode("\n", $lines));
    }


    /**
     * @return array<string, list<mixed>>
     */
    private static function attributes(mixed $attributes): array
    {
        $normalised = [];
        foreach (self::map($attributes) as $name => $values) {
            $normalised[(string) $name] = array_values(self::map($values));
        }

        return $normalised;
    }


    /**
     * @return array<array-key, mixed> What the schema guarantees to be a map or a list, an empty one otherwise
     */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
