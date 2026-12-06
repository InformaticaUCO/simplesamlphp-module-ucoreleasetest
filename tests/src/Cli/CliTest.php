<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Cli;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Auth\ProcessingFilter;

use function array_slice;
use function file_put_contents;
use function is_resource;
use function method_exists;
use function proc_close;
use function proc_open;
use function stream_get_contents;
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

        [, $stdout] = $this->cli($this->options('passing'));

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
}
