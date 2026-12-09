<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\RulesView;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\RulesView\PhpCode;

final class PhpCodeTest extends TestCase
{
    public function testCodeIsFormattedKeepingQuotesAndComments(): void
    {
        $this->assertSame(
            "// keep\nif (\$a) {\n    \$b = \"x{\$c}\";\n}",
            PhpCode::format("// keep\nif (\$a) { \$b = \"x{\$c}\"; }"),
        );
    }


    public function testCodeThatDoesNotParseIsShownAsWritten(): void
    {
        $this->assertSame('this is not php {', PhpCode::format('this is not php {'));
    }


    public function testPiecesAreTypedAndKeepEveryCharacter(): void
    {
        $this->assertSame(
            [
                ['text' => '$a', 'kind' => 'var'],
                ['text' => ' = ', 'kind' => ''],
                ['text' => "'x'", 'kind' => 'str'],
                ['text' => ' . ', 'kind' => ''],
                ['text' => '1', 'kind' => 'num'],
                ['text' => ';', 'kind' => ''],
            ],
            PhpCode::pieces('$a = \'x\' . 1;'),
        );
    }
}
