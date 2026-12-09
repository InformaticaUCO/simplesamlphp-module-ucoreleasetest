<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\ReleaseCase;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseSerializer;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;

use function file_put_contents;
use function substr_count;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class CaseSerializerTest extends TestCase
{
    public function testTheYamlReadsBackAsTheSameCases(): void
    {
        $case = new ReleaseCase(
            'simulation.yaml',
            'student: gets "uid" # and mail',
            'https://sp.example.org/sp',
            ['uid' => ['student01'], 'employeeNumber' => ['1990', 'true']],
            ['uid' => ['student01'], 'mail' => ['a@example.org', 'ñ: b']],
            ['secret'],
            true,
            true,
            'Made up: what it checks',
        );

        $read = $this->readBack(CaseSerializer::toYaml([$case]));

        $this->assertCount(1, $read);
        $this->assertSame($case->name, $read[0]->name);
        $this->assertSame($case->spEntityId, $read[0]->spEntityId);
        $this->assertSame($case->attributes, $read[0]->attributes);
        $this->assertSame($case->expected, $read[0]->expected);
        $this->assertSame($case->absent, $read[0]->absent);
        $this->assertSame($case->subset, $read[0]->subset);
        $this->assertSame($case->ordered, $read[0]->ordered);
        $this->assertSame($case->description, $read[0]->description);
    }


    public function testAnEmptyCaseStillValidatesAgainstTheSchema(): void
    {
        $case = new ReleaseCase('x.yaml', 'nothing', 'https://sp.example.org/sp', [], []);

        $read = $this->readBack(CaseSerializer::toYaml([$case]));

        $this->assertSame([], $read[0]->attributes);
        $this->assertSame([], $read[0]->expected);
        $this->assertFalse($read[0]->subset);
    }


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase>
     */
    private function readBack(string $yaml): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cases');
        file_put_contents($path, $yaml);
        try {
            return CaseFile::casesIn($path);
        } finally {
            unlink($path);
        }
    }


    public function testRequesterIdsReadBackAndAreLeftOutWhenNone(): void
    {
        $requesterIds = ['https://r.example.org/sp'];
        $with = new ReleaseCase('x.yaml', 'a', 'https://sp.example.org/sp', [], [], requesterIds: $requesterIds);
        $without = new ReleaseCase('x.yaml', 'b', 'https://sp.example.org/sp', [], []);

        $yaml = CaseSerializer::toYaml([$with, $without]);
        $read = $this->readBack($yaml);

        $this->assertSame(['https://r.example.org/sp'], $read[0]->requesterIds);
        $this->assertSame([], $read[1]->requesterIds);
        $this->assertSame(1, substr_count($yaml, 'requesterId'));
    }
}
