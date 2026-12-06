<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function array_map;
use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class CaseFileTest extends TestCase
{
    private const string CASES = __DIR__ . '/../../fixtures/cases';


    public function testAFileHoldsSeveralCases(): void
    {
        $cases = CaseFile::casesIn(self::CASES . '/passing/sp-one.yaml');

        $this->assertEquals(
            [
                new ReleaseCase(
                    'sp-one.yaml',
                    'student gets uid, mail and subject-id',
                    'https://sp-one.example.org/sp',
                    ['uid' => ['student01'], 'mail' => ['student01@example.org'], 'givenName' => ['Ana']],
                    [
                        'uid' => ['student01'],
                        'mail' => ['student01@example.org'],
                        'urn:oasis:names:tc:SAML:attribute:subject-id' => ['student01@example.org'],
                        'chainOrder' => ['config', 'idp'],
                    ],
                ),
                new ReleaseCase(
                    'sp-one.yaml',
                    'staff without mail gets no mail',
                    'https://sp-one.example.org/sp',
                    ['uid' => ['staff01']],
                    [
                        'uid' => ['staff01'],
                        'urn:oasis:names:tc:SAML:attribute:subject-id' => ['staff01@example.org'],
                        'chainOrder' => ['config', 'idp'],
                    ],
                ),
            ],
            $cases,
        );
    }


    public function testADirectoryGivesTheCasesOfEveryYamlFileInNameOrder(): void
    {
        $cases = CaseFile::casesIn(self::CASES . '/passing');

        $this->assertSame(
            [
                'sp-one.yaml > student gets uid, mail and subject-id',
                'sp-one.yaml > staff without mail gets no mail',
                'sp-two.yaml > staff gets the staff-only attribute',
            ],
            array_map(static fn (ReleaseCase $case): string => "$case->file > $case->name", $cases),
        );
    }


    public function testAFileThatIsNotACaseFileIsAnError(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'case');
        file_put_contents($path, "cases:\n  no sp:\n    attributes: {uid: [a]}\n    expected: {uid: [a]}\n");

        try {
            $this->expectException(CaseFileException::class);
            $this->expectExceptionMessage("'no sp'");
            CaseFile::casesIn($path);
        } finally {
            unlink($path);
        }
    }


    public function testInvalidYamlIsAnError(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'case');
        file_put_contents($path, "cases: [unclosed\n");

        try {
            $this->expectException(CaseFileException::class);
            CaseFile::casesIn($path);
        } finally {
            unlink($path);
        }
    }


    public function testAMissingPathIsAnError(): void
    {
        $this->expectException(CaseFileException::class);

        CaseFile::casesIn(self::CASES . '/no-such-dir');
    }
}
