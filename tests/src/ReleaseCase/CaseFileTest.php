<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function array_map;
use function file_get_contents;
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
                    path: self::CASES . '/passing/sp-one.yaml',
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
                    path: self::CASES . '/passing/sp-one.yaml',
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


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase>
     */
    private function parse(string $yaml): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'case');
        file_put_contents($path, $yaml);

        try {
            return CaseFile::casesIn($path);
        } finally {
            unlink($path);
        }
    }


    private function assertRejected(string $yaml, string ...$fragments): void
    {
        try {
            $this->parse($yaml);
            $this->fail('The case file should have been rejected.');
        } catch (CaseFileException $e) {
            foreach ($fragments as $fragment) {
                $this->assertStringContainsString($fragment, $e->getMessage());
            }
        }
    }


    public function testTheOptionalKeysDefaultToExactUnorderedComparison(): void
    {
        $cases = $this->parse("cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    expected: {uid: [a]}\n");

        $this->assertEquals(
            new ReleaseCase('', 'c', 's', ['uid' => ['a']], ['uid' => ['a']]),
            $this->withoutFile($cases[0]),
        );
        $this->assertFalse($cases[0]->subset);
        $this->assertFalse($cases[0]->ordered);
        $this->assertSame([], $cases[0]->absent);
        $this->assertNull($cases[0]->description);
    }


    private function withoutFile(ReleaseCase $case): ReleaseCase
    {
        return new ReleaseCase('', $case->name, $case->spEntityId, $case->attributes, $case->expected);
    }


    public function testEveryKeyOfACaseIsRead(): void
    {
        $cases = $this->parse(
            "cases:\n  c:\n    description: Staff do not get the id\n    sp: s\n    attributes: {uid: [a]}\n"
            . "    expected: {uid: [a]}\n    absent: [mail, eduPersonTargetedID]\n    mode: subset\n"
            . "    ordered: true\n",
        );

        $this->assertSame('Staff do not get the id', $cases[0]->description);
        $this->assertSame(['mail', 'eduPersonTargetedID'], $cases[0]->absent);
        $this->assertTrue($cases[0]->subset);
        $this->assertTrue($cases[0]->ordered);
    }


    public function testANameIdIsRead(): void
    {
        $cases = $this->parse(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    nameId:\n"
            . "      format: urn:oasis:names:tc:SAML:2.0:nameid-format:persistent\n      value: a\n"
            . "  d:\n    sp: s\n    attributes: {uid: [a]}\n    nameId:\n"
            . "      format: urn:oasis:names:tc:SAML:2.0:nameid-format:transient\n  e:\n    sp: s\n"
            . "    attributes: {uid: [a]}\n",
        );

        $this->assertSame('urn:oasis:names:tc:SAML:2.0:nameid-format:persistent', $cases[0]->nameIdFormat);
        $this->assertSame('a', $cases[0]->nameIdValue);
        $this->assertSame('urn:oasis:names:tc:SAML:2.0:nameid-format:transient', $cases[1]->nameIdFormat);
        $this->assertNull($cases[1]->nameIdValue);
        $this->assertNull($cases[2]->nameIdFormat);
    }


    public function testAValueWithTheTransientFormatIsRejectedNamingTheCase(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    nameId:\n"
            . "      format: urn:oasis:names:tc:SAML:2.0:nameid-format:transient\n      value: abc\n",
            "case 'c'",
            '/cases/c/nameId',
        );
    }


    public function testANameIdWithoutFormatIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    nameId:\n      value: a\n",
            "case 'c'",
            '/cases/c/nameId',
        );
    }


    public function testExpectedMayBeLeftOutWhenTheCaseOnlyListsAbsentAttributes(): void
    {
        $cases = $this->parse("cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    absent: [mail]\n");

        $this->assertSame([], $cases[0]->expected);
    }


    public function testACaseTakesItsUserFromTheSharedFixtures(): void
    {
        $cases = $this->parse(
            "users:\n  student:\n    uid: [student01]\n    mail: [student01@example.org]\n"
            . "cases:\n  a:\n    sp: s\n    user: student\n    expected: {uid: [student01]}\n"
            . "  b:\n    sp: t\n    user: student\n    expected: {}\n",
        );

        $this->assertSame(['uid' => ['student01'], 'mail' => ['student01@example.org']], $cases[0]->attributes);
        $this->assertSame($cases[0]->attributes, $cases[1]->attributes);
    }


    public function testAnUnknownUserFixtureNamesFileCaseAndPath(): void
    {
        $this->assertRejected(
            "users:\n  student: {uid: [a]}\ncases:\n  c:\n    sp: s\n    user: studnet\n    expected: {}\n",
            'studnet',
            "case 'c'",
            '/cases/c/user',
        );
    }


    public function testACaseWithBothUserAndAttributesIsRejected(): void
    {
        $this->assertRejected(
            "users:\n  student: {uid: [a]}\ncases:\n  c:\n    sp: s\n    user: student\n    attributes: {uid: [a]}\n",
            "case 'c'",
        );
    }


    public function testACaseWithNeitherUserNorAttributesIsRejected(): void
    {
        $this->assertRejected("cases:\n  c:\n    sp: s\n    expected: {}\n", "case 'c'");
    }


    public function testAnUnknownKeyIsRejectedWithFileCaseAndPath(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    expcted: {uid: [a]}\n",
            "case 'c'",
            '/cases/c',
            'expcted',
        );
    }


    public function testAnUnknownTopLevelKeyIsRejected(): void
    {
        $this->assertRejected("cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\nuser: {}\n", '/', 'user');
    }


    public function testAWrongTypeIsRejectedWithItsPath(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    ordered: yes please\n",
            "case 'c'",
            '/cases/c/ordered',
        );
    }


    public function testAWrongModeIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    mode: partial\n",
            '/cases/c/mode',
        );
    }


    public function testAScalarWhereAListOfValuesGoesIsRejectedWithItsPath(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: a}\n",
            '/cases/c/attributes/uid',
        );
    }


    public function testAnAbsentAttributeThatIsNotAStringIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    absent: [[mail]]\n",
            '/cases/c/absent/0',
        );
    }


    public function testTheErrorNamesTheFileRelativeToTheCasesPath(): void
    {
        try {
            CaseFile::casesIn(self::CASES . '/invalid');
            $this->fail('The directory should have been rejected.');
        } catch (CaseFileException $e) {
            $this->assertStringStartsWith('typo.yaml: ', $e->getMessage());
        }
    }


    public function testTheJsonSchemaShipsWithTheModule(): void
    {
        $schema = __DIR__ . '/../../../schema/release-cases.schema.json';

        $this->assertJson((string) file_get_contents($schema));
    }


    public function testAnAttributeInBothAbsentAndExpectedIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    expected: {mail: [m]}\n    absent: [mail]\n",
            "case 'c' at /cases/c/absent",
            "'mail' is also in 'expected'",
        );
    }


    public function testAValueThatIsNotAStringIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    expected: {employeeNumber: [1990]}\n",
            '/cases/c/expected/employeeNumber/0',
        );
    }


    public function testRequesterIdsAreReadAndDefaultToNone(): void
    {
        $cases = $this->parse(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n"
            . "    requesterId: [https://a.example.org/sp, https://b.example.org/sp]\n"
            . "  d:\n    sp: s\n    attributes: {uid: [a]}\n",
        );

        $this->assertSame(['https://a.example.org/sp', 'https://b.example.org/sp'], $cases[0]->requesterIds);
        $this->assertSame([], $cases[1]->requesterIds);
    }


    public function testARequesterIdThatIsNotAListIsRejected(): void
    {
        $this->assertRejected(
            "cases:\n  c:\n    sp: s\n    attributes: {uid: [a]}\n    requesterId: https://a.example.org/sp\n",
            "case 'c'",
            '/cases/c/requesterId',
        );
    }
}
