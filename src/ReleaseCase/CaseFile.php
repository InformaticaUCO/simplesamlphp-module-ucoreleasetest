<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function array_is_list;
use function basename;
use function file_exists;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_dir;
use function is_string;
use function rtrim;
use function sort;
use function sprintf;
use function strlen;
use function substr;

/**
 * Reads release cases from a YAML file, or from every `.yaml` and `.yml` file under a directory.
 *
 * ```yaml
 * cases:
 *   <case name>:
 *     sp: <SP entity ID>
 *     attributes: {<name>: [<value>, ...]}
 *     expected: {<name>: [<value>, ...]}
 * ```
 */
final class CaseFile
{
    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> Files in name order, cases in file order
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException
     */
    public static function casesIn(string $path): array
    {
        if (!file_exists($path)) {
            throw new CaseFileException(sprintf("The cases path '%s' does not exist.", $path));
        }
        if (!is_dir($path)) {
            return self::load($path, basename($path));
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

        $cases = [];
        foreach ($files as $file) {
            $cases = [...$cases, ...self::load("$path/$file", $file)];
        }

        return $cases;
    }


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase>
     */
    private static function load(string $path, string $file): array
    {
        try {
            $data = Yaml::parse((string) file_get_contents($path));
        } catch (ParseException $e) {
            throw new CaseFileException(sprintf('%s: %s', $file, $e->getMessage()), 0, $e);
        }
        if (!is_array($data) || !is_array($data['cases'] ?? null) || array_is_list($data['cases'])) {
            throw new CaseFileException(sprintf("%s: expected a 'cases' map of case name to case.", $file));
        }

        $cases = [];
        foreach ($data['cases'] as $name => $case) {
            $name = (string) $name;
            if (!is_array($case) || !is_string($case['sp'] ?? null)) {
                throw new CaseFileException(sprintf("%s: case '%s' needs 'sp', the SP entity ID.", $file, $name));
            }
            $cases[] = new ReleaseCase(
                $file,
                $name,
                $case['sp'],
                self::attributes($file, $name, 'attributes', $case),
                self::attributes($file, $name, 'expected', $case),
            );
        }

        return $cases;
    }


    /**
     * @param array<mixed> $case
     * @return array<string, list<mixed>>
     */
    private static function attributes(string $file, string $name, string $key, array $case): array
    {
        $attributes = $case[$key] ?? null;
        if (!is_array($attributes) || ($attributes !== [] && array_is_list($attributes))) {
            throw new CaseFileException(sprintf(
                "%s: case '%s' needs '%s', a map of attribute name to a list of values.",
                $file,
                $name,
                $key,
            ));
        }

        $normalised = [];
        foreach ($attributes as $attribute => $values) {
            if (!is_array($values) || !array_is_list($values)) {
                throw new CaseFileException(sprintf(
                    "%s: case '%s', %s '%s': the values must be a list.",
                    $file,
                    $name,
                    $key,
                    $attribute,
                ));
            }
            $normalised[(string) $attribute] = $values;
        }

        return $normalised;
    }
}
