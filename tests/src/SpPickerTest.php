<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\SpPicker;

use function array_column;

final class SpPickerTest extends TestCase
{
    private const array NAMES = [
        'https://one.example.org/sp' => ['Library portal', 'Portal'],
        'urn:two' => [],
    ];


    public function testReturnsTheDisplayNameAndTheEntityIdSeparately(): void
    {
        $options = SpPicker::options(self::NAMES);

        $this->assertSame('Library portal', $options[0]['name']);
        $this->assertSame('https://one.example.org/sp', $options[0]['entityId']);
        $this->assertNull($options[1]['name']);
        $this->assertSame('urn:two', $options[1]['entityId']);
    }


    public function testMarksThePickedOption(): void
    {
        $options = SpPicker::options(self::NAMES, '', 'urn:two');

        $this->assertFalse($options[0]['selected']);
        $this->assertTrue($options[1]['selected']);
    }


    public function testTheSearchMatchesNamesAndEntityIdsButKeepsThePicked(): void
    {
        $options = SpPicker::options(self::NAMES, 'LIBRARY', 'urn:two');

        $this->assertSame(['https://one.example.org/sp', 'urn:two'], array_column($options, 'entityId'));
        $this->assertSame(['urn:two'], array_column(SpPicker::options(self::NAMES, 'urn'), 'entityId'));
    }


    public function testSortsByDisplayNameOrElseByEntityId(): void
    {
        $options = SpPicker::options([
            'urn:zeta' => [],
            'https://b.example.org' => ['beta portal'],
            'urn:alpha' => [],
            'https://a.example.org' => ['Campus'],
            'urn:sp10' => ['SP 10'],
            'urn:sp2' => ['SP 2'],
        ]);

        $this->assertSame(
            ['https://b.example.org', 'https://a.example.org', 'urn:sp2', 'urn:sp10', 'urn:alpha', 'urn:zeta'],
            array_column($options, 'entityId'),
        );
    }


    /**
     * @requires extension intl
     */
    public function testSortsAccentedNamesWithTheirLetter(): void
    {
        $options = SpPicker::options([
            'urn:z' => ['Zoología'],
            'urn:a' => ['Área de personal'],
            'urn:b' => ['Biblioteca'],
        ]);

        $this->assertSame(['urn:a', 'urn:b', 'urn:z'], array_column($options, 'entityId'));
    }
}
