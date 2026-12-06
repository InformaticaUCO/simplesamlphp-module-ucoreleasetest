<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use function array_fill;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_pop;
use function array_shift;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function getcwd;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function max;
use function mkdir;
use function pathinfo;
use function preg_replace;
use function realpath;
use function scandir;
use function sort;
use function sprintf;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function trim;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PATHINFO_FILENAME;

/**
 * What a case releases, recorded in a file the admin commits: one per case, with sorted attribute names and values so
 * the same configuration always gives the same bytes. The NameID is recorded by format, and by value when a real login
 * sends the same one.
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
        $files = [];
        foreach ($cases as $case) {
            $owners[self::relativePathFor($case)][] = $case->label();
            $files[dirname(self::relativePathFor($case))][$case->file] = true;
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
        foreach ($files as $dir => $names) {
            if (count($names) > 1) {
                $lines[] = sprintf(
                    'These case files share the golden directory %s, rename one: %s.',
                    $dir,
                    implode(', ', array_keys($names)),
                );
            }
        }
        if ($lines !== []) {
            throw new CaseFileException(implode("\n", $lines));
        }
    }


    /**
     * Golden paths are relative to `--cases`, so the same case file run through another `--cases` can map to the
     * golden directory of a different case file. Each golden file records its case file, which catches that.
     *
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException When a golden directory of these cases
     *     holds golden files of another case file
     */
    public function assertOwnership(array $cases): void
    {
        $lines = [];
        foreach ($this->sourcesByDirectory($cases) as $dir => $source) {
            $others = [];
            foreach ($this->goldenFilesIn($dir) as $recorded) {
                if ($recorded !== $source && $this->isLive($recorded)) {
                    $others[$recorded] = true;
                }
            }
            foreach (array_keys($others) as $other) {
                $lines[] = sprintf(
                    '%s holds the golden files of %s, not of %s. Golden paths are relative to --cases: run with the'
                    . ' --cases that wrote them.',
                    $dir,
                    $other,
                    $source,
                );
            }
        }
        if ($lines !== []) {
            throw new CaseFileException(implode("\n", $lines));
        }
    }


    /**
     * The golden files in the golden directories of these cases' files that belong to no case: their case file wrote
     * them for a case that is not there any more, or their case file is gone (renamed or moved). Files of other
     * existing case files, and other `.json` files, are left alone.
     *
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     * @return list<string> Paths, sorted
     */
    public function orphans(array $cases): array
    {
        $owned = array_map($this->pathFor(...), $cases);
        $orphans = [];
        foreach ($this->sourcesByDirectory($cases) as $dir => $source) {
            foreach ($this->goldenFilesIn($dir) as $file => $recorded) {
                if (($recorded === $source || !$this->isLive($recorded)) && !in_array($file, $owned, true)) {
                    $orphans[] = $file;
                }
            }
        }
        sort($orphans);

        return $orphans;
    }


    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     * @return array<string, string> Golden directory => the case file that writes it, as recorded in its golden files
     */
    private function sourcesByDirectory(array $cases): array
    {
        $sources = [];
        foreach ($cases as $case) {
            $sources[dirname($this->pathFor($case))] = $this->sourceOf($case);
        }

        return $sources;
    }


    /**
     * @return array<string, string> Each golden file directly in the directory => the case file it records
     */
    private function goldenFilesIn(string $dir): array
    {
        $files = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $entry) {
            $file = "$dir/$entry";
            if (!str_ends_with($entry, '.json') || !is_file($file)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && is_string($data['file'] ?? null)) {
                $files[$file] = $data['file'];
            }
        }

        return $files;
    }


    /**
     * Whether the case file a golden file records still exists.
     */
    private function isLive(string $recorded): bool
    {
        return is_file("$this->directory/$recorded");
    }


    /**
     * The case file relative to the golden directory, which does not depend on what `--cases` points at nor on how
     * it spells the path.
     */
    private function sourceOf(ReleaseCase $case): string
    {
        $file = $case->path ?? $case->file;
        $from = self::segments(realpath($this->directory) ?: $this->directory);
        $to = self::segments(realpath($file) ?: $file);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return implode('/', [...array_fill(0, count($from), '..'), ...$to]);
    }


    /**
     * @return list<string> The absolute path's segments, with `.` and `..` resolved without touching the filesystem
     */
    private static function segments(string $path): array
    {
        if (!str_starts_with($path, '/')) {
            $path = getcwd() . '/' . $path;
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }

        return $segments;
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

        $golden = [
            'file' => $this->sourceOf($result->case),
            'sp' => $result->case->spEntityId,
            'case' => $result->case->name,
            'released' => self::sorted($released),
        ];
        if ($result->nameId !== null) {
            $golden['nameId'] = ['format' => $result->nameId->format];
            if ($result->nameId->reproducible) {
                $golden['nameId']['value'] = $result->nameId->value;
            }
        }

        return json_encode(
            $golden,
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
