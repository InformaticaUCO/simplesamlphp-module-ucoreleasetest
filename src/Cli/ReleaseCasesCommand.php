<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Cli;

use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseRunner;
use Throwable;

use function array_filter;
use function count;
use function fwrite;
use function implode;
use function in_array;
use function is_dir;
use function is_file;
use function is_string;
use function sprintf;
use function str_starts_with;
use function strpos;
use function substr;

/**
 * The `ucoreleasetest` command: runs an installation's release cases and prints the failures.
 *
 * Exit codes: 0 all cases pass, 1 case failures or chain errors, 2 usage or case file errors.
 */
final class ReleaseCasesCommand
{
    public const int PASSED = 0;

    public const int FAILED = 1;

    public const int USAGE = 2;

    private const array OPTIONS = ['config', 'metadata', 'cases'];

    private const string USAGE_TEXT = <<<'TEXT'
        Usage: ucoreleasetest --config=<dir> --metadata=<dir> --cases=<path> [--require-names]

          --config=<dir>    Directory with the installation's config.php
          --metadata=<dir>  Directory with the installation's flat-file metadata
          --cases=<path>    A case file, or a directory searched for .yaml and .yml files
          --require-names   Fail when a filter has no name

        Before the cases, the chain of every SP in the metadata is built and checked: load, precondition and
        name errors fail the run, duplicate names only warn.

        Exit codes: 0 all cases pass, 1 case failures or chain errors, 2 usage or case file errors.
        TEXT;


    /**
     * @param list<string> $args The arguments after the script name
     * @param resource $stdout
     * @param resource $stderr
     */
    public function run(array $args, $stdout, $stderr): int
    {
        $options = self::parse($args);
        if (is_string($options)) {
            fwrite($stderr, $options . "\n\n" . self::USAGE_TEXT . "\n");

            return self::USAGE;
        }
        if (!is_file($options['config'] . '/config.php')) {
            fwrite($stderr, sprintf("No config.php in '%s'.\n", $options['config']));

            return self::USAGE;
        }
        if (!is_dir($options['metadata'])) {
            fwrite($stderr, sprintf("The metadata directory '%s' does not exist.\n", $options['metadata']));

            return self::USAGE;
        }

        try {
            $runner = CaseRunner::forInstallation($options['config'], $options['metadata']);
            $loadCheck = $runner->loadCheck($options['require-names']);
            $results = $runner->runPath($options['cases']);
        } catch (CaseFileException $e) {
            fwrite($stderr, $e->getMessage() . "\n");

            return self::USAGE;
        } catch (Throwable $e) {
            fwrite($stderr, sprintf("Could not load the installation: %s\n", $e->getMessage()));

            return self::USAGE;
        }

        foreach ($loadCheck->warnings as $warning) {
            fwrite($stdout, "WARN  $warning\n");
        }
        foreach ($loadCheck->errors as $error) {
            fwrite($stdout, "ERROR $error\n");
        }

        foreach ($results as $result) {
            $lines = [$result->passed() ? 'PASS ' . $result->case->label() : 'FAIL ' . $result->failureMessage()];
            foreach ($result->skippedLines() as $skipped) {
                $lines[] = '  skipped:   ' . $skipped;
            }
            fwrite($stdout, implode("\n", $lines) . "\n");
        }

        $failed = count(array_filter($results, static fn ($result): bool => !$result->passed()));
        fwrite($stdout, sprintf("\n%d cases, %d failed\n", count($results), $failed));

        if ($loadCheck->errors !== []) {
            fwrite($stdout, sprintf("%d load errors\n", count($loadCheck->errors)));
        }

        return $failed === 0 && $loadCheck->passed() ? self::PASSED : self::FAILED;
    }


    /**
     * @param list<string> $args
     * @return array{config: string, metadata: string, cases: string, require-names: bool}|string
     *     The options, or what is wrong
     */
    private static function parse(array $args): array|string
    {
        $options = [];
        $requireNames = false;
        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];
            if (!str_starts_with($arg, '--')) {
                return sprintf("Unexpected argument '%s'.", $arg);
            }
            if ($arg === '--require-names') {
                $requireNames = true;
                continue;
            }
            $equals = strpos($arg, '=');
            $name = substr($arg, 2, $equals === false ? null : $equals - 2);
            if (!in_array($name, self::OPTIONS, true)) {
                return sprintf("Unknown option '%s'.", $arg);
            }
            if ($equals !== false) {
                $options[$name] = substr($arg, $equals + 1);
            } elseif (isset($args[$i + 1])) {
                $options[$name] = $args[++$i];
            } else {
                return sprintf("The option '--%s' needs a value.", $name);
            }
        }

        foreach (self::OPTIONS as $name) {
            if (($options[$name] ?? '') === '') {
                return sprintf("The option '--%s' is required.", $name);
            }
        }

        $options['require-names'] = $requireNames;

        return $options;
    }
}
