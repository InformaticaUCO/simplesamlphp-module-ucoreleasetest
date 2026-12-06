<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function array_is_list;
use function array_map;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function json_encode;
use function ksort;
use function max;
use function mkdir;
use function pathinfo;
use function preg_replace;
use function rtrim;
use function sort;
use function sprintf;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PATHINFO_FILENAME;

/**
 * What a case releases, recorded in a file the admin commits: one per case, with sorted attribute names and values so
 * the same configuration always gives the same bytes.
 */
final readonly class GoldenFile
{
    public const string MISSING = 'missing';

    public const string MATCHES = 'matches';

    public const string STALE = 'stale';


    public function __construct(
        private string $directory,
    ) {
    }


    /**
     * The golden file of a case: the case file's path without extension, then the case's name as a slug.
     */
    public function pathFor(ReleaseCase $case): string
    {
        return "$this->directory/" . self::relativePathFor($case);
    }


    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException When two cases share a golden file
     */
    public static function assertUniquePaths(array $cases): void
    {
        $owners = [];
        foreach ($cases as $case) {
            $owners[self::relativePathFor($case)][] = $case->label();
        }
        $lines = [];
        foreach ($owners as $path => $labels) {
            if (count($labels) > 1) {
                $lines[] = sprintf(
                    'These cases share the golden file %s, rename one: %s.',
                    $path,
                    implode(', ', $labels),
                );
            }
        }
        if ($lines !== []) {
            throw new CaseFileException(implode("\n", $lines));
        }
    }


    /**
     * The `.json` files in the directory that belong to none of the cases: their case was renamed or deleted.
     *
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     * @return list<string> Paths, sorted
     */
    public function orphans(array $cases): array
    {
        $root = rtrim($this->directory, '/');
        if (!is_dir($root)) {
            return [];
        }
        $owned = array_map(self::relativePathFor(...), $cases);
        $orphans = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($file->isFile() && $file->getExtension() === 'json' && !in_array($relative, $owned, true)) {
                $orphans[] = "$this->directory/$relative";
            }
        }
        sort($orphans);

        return $orphans;
    }


    private static function relativePathFor(ReleaseCase $case): string
    {
        $dir = dirname($case->file);
        $base = ($dir === '.' ? '' : $dir . '/') . pathinfo($case->file, PATHINFO_FILENAME);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($case->name)), '-');

        return "$base/" . ($slug === '' ? 'case' : $slug) . '.json';
    }


    public function render(CaseResult $result): string
    {
        $released = $result->chain->attributes ?? [];
        ksort($released);

        return json_encode(
            [
                'sp' => $result->case->spEntityId,
                'case' => $result->case->name,
                'released' => self::sorted($released),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ) . "\n";
    }


    public function write(CaseResult $result): void
    {
        $path = $this->pathFor($result->case);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $this->render($result));
    }


    /**
     * @return self::MISSING|self::MATCHES|self::STALE
     */
    public function status(CaseResult $result): string
    {
        $path = $this->pathFor($result->case);
        if (!is_file($path)) {
            return self::MISSING;
        }

        return file_get_contents($path) === $this->render($result) ? self::MATCHES : self::STALE;
    }


    /**
     * A line diff from the committed golden file to what the case releases now.
     */
    public function diff(CaseResult $result): string
    {
        $old = explode("\n", trim((string) file_get_contents($this->pathFor($result->case))));
        $new = explode("\n", trim($this->render($result)));

        $lengths = [];
        for ($i = count($old) - 1; $i >= 0; $i--) {
            for ($j = count($new) - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $old[$i] === $new[$j]
                    ? 1 + ($lengths[$i + 1][$j + 1] ?? 0)
                    : max($lengths[$i + 1][$j] ?? 0, $lengths[$i][$j + 1] ?? 0);
            }
        }

        $lines = [];
        $i = $j = 0;
        while ($i < count($old) && $j < count($new)) {
            if ($old[$i] === $new[$j]) {
                $i++;
                $j++;
            } elseif (($lengths[$i + 1][$j] ?? 0) >= ($lengths[$i][$j + 1] ?? 0)) {
                $lines[] = '-' . $old[$i++];
            } else {
                $lines[] = '+' . $new[$j++];
            }
        }
        while ($i < count($old)) {
            $lines[] = '-' . $old[$i++];
        }
        while ($j < count($new)) {
            $lines[] = '+' . $new[$j++];
        }

        return implode("\n", $lines);
    }


    private static function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            $values = array_map(self::sorted(...), $value);
            sort($values);

            return $values;
        }
        ksort($value);

        return array_map(self::sorted(...), $value);
    }
}
