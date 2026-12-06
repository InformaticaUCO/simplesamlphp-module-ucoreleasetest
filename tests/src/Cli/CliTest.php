<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Cli;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Auth\ProcessingFilter;

use function array_diff;
use function array_slice;
use function basename;
use function copy;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function is_file;
use function is_resource;
use function json_decode;
use function method_exists;
use function mkdir;
use function proc_close;
use function proc_open;
use function random_int;
use function rename;
use function rmdir;
use function scandir;
use function str_replace;
use function stream_get_contents;
use function strpos;
use function symlink;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const PHP_BINARY;

final class CliTest extends TestCase
{
    private const string BIN = __DIR__ . '/../../../bin/ucoreleasetest';

    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string CLEAN = __DIR__ . '/../../fixtures/clean';

    private const string CASES = __DIR__ . '/../../fixtures/cases';


    /**
     * @param list<string> $args
     * @return array{int, string, string} Exit code, stdout and stderr
     */
    private function cli(array $args): array
    {
        $process = proc_open(
            [PHP_BINARY, self::BIN, ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertTrue(is_resource($process));
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }


    /**
     * @return list<string>
     */
    private function options(string $cases, string $installation = self::INSTALLATION): array
    {
        return [
            '--config=' . $installation . '/config',
            '--metadata=' . $installation . '/metadata',
            '--cases=' . self::CASES . "/$cases",
        ];
    }


    /**
     * Runs the installation's metadata against a case file made on the spot.
     *
     * @return array{int, string, string}
     */
    private function cliWithCase(string $yaml): array
    {
        $file = tempnam(sys_get_temp_dir(), 'case') . '.yaml';
        file_put_contents($file, $yaml);
        try {
            return $this->cli([...array_slice($this->options('passing'), 0, 2), "--cases=$file"]);
        } finally {
            unlink($file);
        }
    }


    private function goldenDir(): string
    {
        $dir = sys_get_temp_dir() . '/golden' . random_int(0, PHP_INT_MAX);
        mkdir($dir);

        return $dir;
    }


    private function removeDir(string $dir): void
    {
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            is_file("$dir/$entry") ? unlink("$dir/$entry") : $this->removeDir("$dir/$entry");
        }
        rmdir($dir);
    }


    public function testWritingGoldenFilesWritesOneDeterministicFilePerCase(): void
    {
        $dir = $this->goldenDir();
        try {
            [$code, $stdout] = $this->cli([
                ...$this->options('passing', self::CLEAN),
                "--golden=$dir",
                '--write-golden',
            ]);

            $this->assertSame(0, $code);
            $this->assertStringContainsString('3 cases, 0 failed', $stdout);
            $files = glob("$dir/*/*.json") ?: [];
            $this->assertCount(3, $files);
            $content = (string) file_get_contents($dir . '/sp-one/student-gets-uid-mail-and-subject-id.json');
            $this->assertStringContainsString('"sp": "https://sp-one.example.org/sp"', $content);
            $this->assertLessThan(strpos($content, '"uid"'), strpos($content, '"chainOrder"'));
            $this->assertStringEndsWith("}\n", $content);
        } finally {
            $this->removeDir($dir);
        }
    }


    public function testGoldenFilesRecordTheNameIdAndItsValueWhenReproducible(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'case') . '.yaml';
        file_put_contents($file, "cases:\n"
            . "  persistent:\n    sp: https://sp-identifiers.example.org/sp\n"
            . "    attributes: {uid: [a], schacHomeOrganization: [example.org]}\n    mode: subset\n"
            . "  transient:\n    sp: https://sp-one.example.org/sp\n    attributes: {uid: [a]}\n    mode: subset\n");
        $dir = $this->goldenDir();
        try {
            [, $stdout] = $this->cli(
                [...array_slice($this->options('passing'), 0, 2), "--cases=$file", "--golden=$dir", '--write-golden'],
            );

            $this->assertStringContainsString('2 cases, 0 failed', $stdout);
            $base = $dir . '/' . basename($file, '.yaml');
            $persistent = json_decode((string) file_get_contents("$base/persistent.json"), true);
            $transient = json_decode((string) file_get_contents("$base/transient.json"), true);
            $this->assertIsArray($persistent);
            $this->assertIsArray($transient);
            $nameId = $persistent['nameId'] ?? null;
            $this->assertIsArray($nameId);
            $this->assertSame('urn:oasis:names:tc:SAML:2.0:nameid-format:persistent', $nameId['format'] ?? null);
            $this->assertArrayHasKey('value', $nameId);
            $this->assertSame(
                ['format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient'],
                $transient['nameId'] ?? null,
            );
        } finally {
            unlink($file);
            $this->removeDir($dir);
        }
    }


    public function testAFailingNameIdPrintsTheExpectedAndTheReleasedOne(): void
    {
        [$code, $stdout] = $this->cliWithCase(
            "cases:\n  wrong:\n    sp: https://sp-one.example.org/sp\n    attributes: {uid: [a]}\n"
            . "    mode: subset\n    nameId:\n      format: urn:oasis:names:tc:SAML:2.0:nameid-format:persistent\n"
            . "      value: abc\n",
        );

        $this->assertSame(1, $code);
        $this->assertStringContainsString(
            '  nameId:    expected format urn:oasis:names:tc:SAML:2.0:nameid-format:persistent, value abc, '
            . 'released format urn:oasis:names:tc:SAML:2.0:nameid-format:transient, value ',
            $stdout,
        );
    }


    public function testGoldenFilesThatMatchPass(): void
    {
        $dir = $this->goldenDir();
        try {
            $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir", '--write-golden']);
            [$code, $stdout] = $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir"]);

            $this->assertSame(0, $code);
            $this->assertStringContainsString('3 cases, 0 failed', $stdout);
        } finally {
            $this->removeDir($dir);
        }
    }


    public function testAStaleGoldenFileFailsWithTheDiffAndTheCommandToUpdate(): void
    {
        $dir = $this->goldenDir();
        try {
            $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir", '--write-golden']);
            $file = $dir . '/sp-one/student-gets-uid-mail-and-subject-id.json';
            file_put_contents($file, str_replace('"uid"', '"mail"', (string) file_get_contents($file)));
            [$code, $stdout] = $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir"]);

            $this->assertSame(1, $code);
            $this->assertStringContainsString(
                'STALE sp-one.yaml > https://sp-one.example.org/sp > student gets uid',
                $stdout,
            );
            $this->assertStringContainsString('-        "mail"', $stdout);
            $this->assertStringContainsString('+        "uid"', $stdout);
            $this->assertStringContainsString('--write-golden', $stdout);
        } finally {
            $this->removeDir($dir);
        }
    }


    public function testAMissingGoldenFileFailsUnlessWriting(): void
    {
        $dir = $this->goldenDir();
        try {
            [$code, $stdout] = $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir"]);

            $this->assertSame(1, $code);
            $this->assertStringContainsString('MISSING sp-one.yaml', $stdout);
            $this->assertStringContainsString('--write-golden', $stdout);
        } finally {
            $this->removeDir($dir);
        }
    }


    public function testWriteGoldenWithoutADirectoryIsAUsageError(): void
    {
        [$code, , $stderr] = $this->cli([...$this->options('passing'), '--write-golden']);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('--golden', $stderr);
    }


    public function testPassingCasesExitWithZero(): void
    {
        [$code, $stdout] = $this->cli($this->options('passing', self::CLEAN));

        $this->assertSame(0, $code);
        $this->assertStringContainsString('PASS sp-one.yaml > https://sp-one.example.org/sp > student gets', $stdout);
        $this->assertStringContainsString('3 cases, 0 failed', $stdout);
    }


    public function testFailingCasesExitWithOneAndPrintTheDiff(): void
    {
        [$code, $stdout] = $this->cli($this->options('failing/missing.yaml'));

        $this->assertSame(1, $code);
        $this->assertStringContainsString('FAIL missing.yaml > https://sp-one.example.org/sp > ', $stdout);
        $this->assertStringContainsString('  missing:   ', $stdout);
        $this->assertStringContainsString('1 cases, 1 failed', $stdout);
    }


    public function testEachDifferenceNamesTheFiltersThatTouchedTheAttribute(): void
    {
        [$code, $stdout] = $this->cliWithCase(<<<'YAML'
            cases:
              limited away:
                sp: https://sp-one.example.org/sp
                attributes: {uid: [student01]}
                expected:
                  uid: [student01]
                  urn:oasis:names:tc:SAML:attribute:subject-id: [student01@example.org]
                  chainOrder: [config, idp]
                  eduPersonAffiliation: [member]
            YAML);

        $this->assertSame(1, $code);
        $this->assertStringContainsString(
            "  missing:   eduPersonAffiliation: [\"member\"]\n"
            . '    touched by: core:AttributeAdd (50) at authproc.idp,'
            . ' core:AttributeLimit (70) at https://sp-one.example.org/sp',
            $stdout,
        );
    }


    public function testSkippedFiltersAreListedPerCase(): void
    {
        [, $stdout] = $this->cliWithCase(<<<'YAML'
            cases:
              with skips:
                sp: https://sp-four.example.org/sp
                attributes: {uid: [student01]}
                expected: {}
            YAML);

        $this->assertStringContainsString(
            '  skipped:   consent:Consent (85) at https://sp-four.example.org/sp: ',
            $stdout,
        );
        $this->assertStringContainsString('  skipped:   core:Log (87) at https://sp-four.example.org/sp: ', $stdout);
    }


    public function testAChainErrorExitsWithOne(): void
    {
        [$code, $stdout] = $this->cliWithCase(<<<'YAML'
            cases:
              broken:
                sp: https://sp-throws.example.org/sp
                attributes: {uid: [student01]}
                expected: {}
            YAML);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('  error:     ', $stdout);
    }


    public function testTheOutputHasNoColourCodes(): void
    {
        [, $stdout] = $this->cli($this->options('failing'));

        $this->assertStringNotContainsString("\e[", $stdout);
    }


    public function testAMissingOptionIsAUsageErrorWithExitCodeTwo(): void
    {
        [$code, $stdout, $stderr] = $this->cli(['--config=' . self::INSTALLATION . '/config']);

        $this->assertSame(2, $code);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('--metadata', $stderr);
        $this->assertStringContainsString('Usage:', $stderr);
    }


    public function testAnUnknownOptionIsAUsageError(): void
    {
        [$code, , $stderr] = $this->cli([...$this->options('passing'), '--nope']);

        $this->assertSame(2, $code);
        $this->assertStringContainsString("Unknown option '--nope'", $stderr);
    }


    public function testACaseFileErrorExitsWithTwo(): void
    {
        [$code, , $stderr] = $this->cli($this->options('does-not-exist'));

        $this->assertSame(2, $code);
        $this->assertStringContainsString('does not exist', $stderr);
    }


    public function testAMissingConfigDirectoryExitsWithTwo(): void
    {
        [$code, , $stderr] = $this->cli([
            '--config=' . self::INSTALLATION . '/nope',
            '--metadata=' . self::INSTALLATION . '/metadata',
            '--cases=' . self::CASES . '/passing',
        ]);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('config.php', $stderr);
    }


    public function testTheOptionsCanBeGivenAsSeparateArguments(): void
    {
        [$code] = $this->cli([
            '--config', self::CLEAN . '/config',
            '--metadata', self::CLEAN . '/metadata',
            '--cases', self::CASES . '/passing',
        ]);

        $this->assertSame(0, $code);
    }


    public function testALoadErrorInAnSpWithoutCasesFailsTheRunEvenIfEveryCasePasses(): void
    {
        [$code, $stdout] = $this->cli($this->options('passing'));

        $this->assertSame(1, $code);
        $this->assertStringContainsString(
            'ERROR load core:AttributeConditionalAdd (71) at https://sp-broken-load.example.org/sp: ',
            $stdout,
        );
        $this->assertStringContainsString('ERROR precondition core:AttributeAdd (72) at', $stdout);
        $this->assertStringContainsString('3 cases, 0 failed', $stdout);
    }


    public function testANameOptionTheSimpleSamlPhpDoesNotSupportFailsTheRun(): void
    {
        if (method_exists(ProcessingFilter::class, 'getFilterName')) {
            $this->markTestSkipped('This SimpleSAMLphp supports %name.');
        }

        [$code, $stdout] = $this->cli($this->options('passing'));

        $this->assertSame(1, $code);
        $this->assertStringContainsString(
            'ERROR name: The filter https://sp-five.example.org/sp at priority 61',
            $stdout,
        );
    }


    public function testUnnamedFiltersFailTheRunOnlyWithRequireNames(): void
    {
        [$code, $stdout] = $this->cli([...$this->options('passing', self::CLEAN), '--require-names']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString(
            'ERROR name: The filter core:AttributeLimit (70) at https://sp-one.example.org/sp has no name.',
            $stdout,
        );
        $this->assertStringContainsString('3 cases, 0 failed', $stdout);
    }


    public function testDuplicateNamesWarnWithoutFailing(): void
    {
        if (!method_exists(ProcessingFilter::class, 'getFilterName')) {
            $this->markTestSkipped('This SimpleSAMLphp does not support %name.');
        }

        [$code, $stdout] = $this->cli([
            '--config=' . __DIR__ . '/../../fixtures/duplicate-names/config',
            '--metadata=' . self::CLEAN . '/metadata',
            '--cases=' . self::CASES . '/passing',
        ]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString(
            "WARN  The name 'Everyone is a member' is used by 2 filters: authproc.idp at priority 50, "
            . 'authproc.idp at priority 80.',
            $stdout,
        );
    }


    public function testTwoCasesSharingAGoldenFileAreACaseFileError(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'case') . '.yaml';
        file_put_contents($file, "cases:\n"
            . "  Staff A:\n    sp: https://sp-one.example.org/sp\n    attributes: {uid: [a]}\n"
            . "  staff-a:\n    sp: https://sp-one.example.org/sp\n    attributes: {uid: [a]}\n");
        $dir = $this->goldenDir();
        try {
            [$code, , $stderr] = $this->cli(
                [...array_slice($this->options('passing'), 0, 2), "--cases=$file", "--golden=$dir", '--write-golden'],
            );

            $this->assertSame(2, $code);
            $this->assertStringContainsString('share the golden file', $stderr);
            $this->assertStringContainsString('Staff A', $stderr);
            $this->assertStringContainsString('staff-a', $stderr);
        } finally {
            unlink($file);
            $this->removeDir($dir);
        }
    }


    public function testAGoldenFileOfNoCaseFailsAndWritingDeletesIt(): void
    {
        $dir = $this->goldenDir();
        try {
            $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir", '--write-golden']);
            $orphan = "$dir/sp-one/renamed-case.json";
            copy("$dir/sp-one/staff-without-mail-gets-no-mail.json", $orphan);

            [$code, $stdout] = $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir"]);
            $this->assertSame(1, $code);
            $this->assertStringContainsString("ORPHAN $orphan", $stdout);

            $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir", '--write-golden']);
            $this->assertFileDoesNotExist($orphan);
            [$code] = $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir"]);
            $this->assertSame(0, $code);
        } finally {
            $this->removeDir($dir);
        }
    }


    public function testRunningOneCaseFileLeavesTheGoldenFilesOfOtherCaseFilesAlone(): void
    {
        $dir = $this->goldenDir();
        try {
            $this->cli([...$this->options('passing', self::CLEAN), "--golden=$dir", '--write-golden']);
            $other = glob("$dir/sp-two/*.json") ?: [];
            $this->assertNotSame([], $other);
            mkdir("$dir/fixtures");
            file_put_contents("$dir/fixtures/data.json", "{}\n");
            $single = [...$this->options('passing/sp-one.yaml', self::CLEAN), "--golden=$dir"];

            [$code, $stdout] = $this->cli($single);
            $this->assertSame(0, $code, $stdout);
            $this->assertStringNotContainsString('ORPHAN', $stdout);

            copy("$dir/sp-one/staff-without-mail-gets-no-mail.json", "$dir/sp-one/renamed-case.json");
            [$code, $stdout] = $this->cli([...$single, '--write-golden']);
            $this->assertSame(0, $code, $stdout);
            $this->assertStringContainsString("DELETED $dir/sp-one/renamed-case.json", $stdout);
            $this->assertFileDoesNotExist("$dir/sp-one/renamed-case.json");
            foreach ([...$other, "$dir/fixtures/data.json"] as $kept) {
                $this->assertFileExists($kept);
            }
        } finally {
            $this->removeDir($dir);
        }
    }


    /**
     * A case directory made on the spot from the passing fixtures: `<relative path> => <fixture in passing/>`.
     *
     * @param array<string, string> $files
     */
    private function caseDir(array $files): string
    {
        $dir = sys_get_temp_dir() . '/cases' . random_int(0, PHP_INT_MAX);
        foreach ($files as $path => $fixture) {
            if (!is_dir(dirname("$dir/$path"))) {
                mkdir(dirname("$dir/$path"), 0777, true);
            }
            copy(self::CASES . "/passing/$fixture", "$dir/$path");
        }

        return $dir;
    }


    /**
     * @return list<string>
     */
    private function installationOptions(): array
    {
        return array_slice($this->options('passing', self::CLEAN), 0, 2);
    }


    public function testRunningANestedCaseFileAloneNeverTouchesTheGoldenFilesOfATopLevelOneWithTheSameName(): void
    {
        $cases = $this->caseDir(['sp-one.yaml' => 'sp-one.yaml', 'sub/sp-one.yaml' => 'sp-two.yaml']);
        $dir = $this->goldenDir();
        try {
            $full = [...$this->installationOptions(), "--cases=$cases", "--golden=$dir"];
            [$code, $stdout] = $this->cli([...$full, '--write-golden']);
            $this->assertSame(0, $code, $stdout);
            $before = glob("$dir/sp-one/*.json") ?: [];
            $this->assertCount(2, $before);

            foreach (["$cases/sub/sp-one.yaml", "$cases/sub"] as $path) {
                $alone = [...$this->installationOptions(), "--cases=$path", "--golden=$dir"];
                foreach ([[], ['--write-golden']] as $write) {
                    [$code, $stdout, $stderr] = $this->cli([...$alone, ...$write]);
                    $this->assertSame(2, $code, $stdout . $stderr);
                    $this->assertStringContainsString('relative to --cases', $stderr);
                    $this->assertStringNotContainsString('DELETED', $stdout);
                    $this->assertSame($before, glob("$dir/sp-one/*.json") ?: []);
                }
            }

            [$code, $stdout] = $this->cli($full);
            $this->assertSame(0, $code, $stdout);
        } finally {
            $this->removeDir($dir);
            $this->removeDir($cases);
        }
    }


    public function testCaseFilesThatDifferOnlyInExtensionAreACaseFileErrorWithGoldenFiles(): void
    {
        $cases = $this->caseDir(['x.yaml' => 'sp-one.yaml', 'x.yml' => 'sp-two.yaml']);
        $dir = $this->goldenDir();
        try {
            [$code, , $stderr] = $this->cli(
                [...$this->installationOptions(), "--cases=$cases", "--golden=$dir", '--write-golden'],
            );
            $this->assertSame(2, $code);
            $this->assertStringContainsString('x.yaml', $stderr);
            $this->assertStringContainsString('x.yml', $stderr);
            $this->assertSame([], glob("$dir/*") ?: []);
        } finally {
            $this->removeDir($dir);
            $this->removeDir($cases);
        }
    }


    public function testACaseFileNameWithGlobCharactersOnlySeesItsOwnGoldenFiles(): void
    {
        $cases = $this->caseDir(['sp[1].yaml' => 'sp-one.yaml', 'sp1.yaml' => 'sp-one.yaml']);
        $dir = $this->goldenDir();
        try {
            $full = [...$this->installationOptions(), "--cases=$cases", "--golden=$dir"];
            $this->cli([...$full, '--write-golden']);
            copy("$dir/sp[1]/staff-without-mail-gets-no-mail.json", "$dir/sp[1]/renamed-case.json");

            [$code, $stdout] = $this->cli($full);
            $this->assertSame(1, $code, $stdout);
            $this->assertStringContainsString("ORPHAN $dir/sp[1]/renamed-case.json", $stdout);
            $this->assertStringNotContainsString("ORPHAN $dir/sp1/", $stdout);
        } finally {
            $this->removeDir($dir);
            $this->removeDir($cases);
        }
    }


    /**
     * Writes the golden files, applies `$change` to the case directory, then expects `--write-golden` and the next
     * compare, run on the case directory `$change` returns, to both exit with zero.
     *
     * @param callable(string): string $change
     */
    private function assertGoldenFilesRecoverAfter(callable $change): void
    {
        $cases = $this->caseDir(['sp-one.yaml' => 'sp-one.yaml', 'sp-two.yaml' => 'sp-two.yaml']);
        $dir = $this->goldenDir();
        try {
            [$code, $stdout] = $this->cli(
                [...$this->installationOptions(), "--cases=$cases", "--golden=$dir", '--write-golden'],
            );
            $this->assertSame(0, $code, $stdout);
            $cases = $change($cases);

            $run = [...$this->installationOptions(), "--cases=$cases", "--golden=$dir"];
            [$code, $stdout, $stderr] = $this->cli([...$run, '--write-golden']);
            $this->assertSame(0, $code, $stdout . $stderr);
            [$code, $stdout, $stderr] = $this->cli($run);
            $this->assertSame(0, $code, $stdout . $stderr);
        } finally {
            $this->removeDir($dir);
            $this->removeDir($cases);
        }
    }


    public function testGoldenFilesRecoverAfterACaseFileIsRenamed(): void
    {
        $this->assertGoldenFilesRecoverAfter(static function (string $cases): string {
            rename("$cases/sp-one.yaml", "$cases/sp-one.yml");

            return $cases;
        });
    }


    public function testGoldenFilesRecoverAfterTheCaseDirectoryIsMoved(): void
    {
        $this->assertGoldenFilesRecoverAfter(static function (string $cases): string {
            rename($cases, "$cases-moved");

            return "$cases-moved";
        });
    }


    public function testACaseDirectoryReachedThroughASymlinkOwnsItsGoldenFiles(): void
    {
        $cases = $this->caseDir(['sp-one.yaml' => 'sp-one.yaml']);
        $link = "$cases-link";
        symlink($cases, $link);
        $dir = $this->goldenDir();
        try {
            [$code, $stdout] = $this->cli(
                [...$this->installationOptions(), "--cases=$cases", "--golden=$dir", '--write-golden'],
            );
            $this->assertSame(0, $code, $stdout);

            [$code, $stdout, $stderr] = $this->cli(
                [...$this->installationOptions(), "--cases=$link", "--golden=$dir"],
            );
            $this->assertSame(0, $code, $stdout . $stderr);
        } finally {
            unlink($link);
            $this->removeDir($dir);
            $this->removeDir($cases);
        }
    }
}
