<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function json_decode;
use function json_encode;
use function preg_match;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * The client-side paste parser in ucoreleasetest.js, run in node: what it does not fully understand goes to the server.
 */
final class PasteParserScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../public/assets/js/ucoreleasetest.js';


    /**
     * @return array<string, array{string, array<string, list<string>>}>
     */
    public static function understood(): array
    {
        return [
            'json lists' => ['{"uid": ["a", "b"], "mail": []}', ['uid' => ['a', 'b'], 'mail' => []]],
            'yaml flow list' => ["uid: [a, b]\nmail: [a@example.org]", ['uid' => ['a', 'b'], 'mail' => ['a@example.org']]],
            'yaml scalar' => ['uid: a', ['uid' => ['a']]],
            'yaml block list' => ["uid:\n  - a\n  - b", ['uid' => ['a', 'b']]],
        ];
    }


    /**
     * @return array<string, array{string}>
     */
    public static function leftToTheServer(): array
    {
        return [
            'yaml flow mapping' => ['{uid: [a, b]}'],
            'quoted value' => ["uid: ['a, b']"],
            'comment' => ['uid: a # comment'],
            'json nested object' => ['{"uid": {"x": 1}}'],
            'json scalar value' => ['{"uid": "a"}'],
            'json number' => ['{"uid": [1]}'],
            'nested yaml mapping' => ["uid:\n  x: 1"],
            'key without values' => ['uid:'],
            'typed yaml scalar' => ['uid: true'],
            'yaml number' => ['uid: [1e3]'],
            'anchor' => ['uid: &x a'],
            'duplicate key' => ["uid: a\nuid: b"],
            'not attributes' => ['just text'],
            'empty' => [''],
        ];
    }


    /**
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('understood')]
    public function testFlatAttributesAreFilledClientSide(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->parse($text));
    }


    #[DataProvider('leftToTheServer')]
    public function testAnythingElseIsLeftToTheServer(string $text): void
    {
        $this->assertNull($this->parse($text));
    }


    private function parse(string $text): mixed
    {
        exec('command -v node', $found, $status);
        if ($status !== 0) {
            $this->markTestSkipped('node is not installed');
        }
        $source = (string) file_get_contents(self::SCRIPT);
        $this->assertSame(1, preg_match('/^    function parseAttributes\(text\) \{\n.*?^    \}\n/ms', $source, $match));

        $file = (string) tempnam(sys_get_temp_dir(), 'urt');
        file_put_contents(
            $file,
            $match[0] . 'process.stdout.write(JSON.stringify(parseAttributes(' . json_encode($text) . ')));',
        );
        exec('node ' . escapeshellarg($file), $output, $status);
        unlink($file);
        $this->assertSame(0, $status);

        return json_decode(implode("\n", $output), true);
    }
}
