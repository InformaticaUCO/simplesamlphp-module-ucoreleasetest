<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView;

use function implode;
use function str_repeat;
use function strtr;

/**
 * A translatable line of a plain-language rule: an English message with %placeholders%, their values
 * and the lines nested under it.
 */
final readonly class Sentence
{
    /**
     * @param array<string, string> $params Placeholder (with its percent signs) => value, never translated
     * @param list<\SimpleSAML\Module\ucoreleasetest\RulesView\Sentence> $children
     * @param string|null $code A block of source code shown under the line, never translated
     */
    public function __construct(
        public string $message,
        public array $params = [],
        public array $children = [],
        public ?string $code = null,
    ) {
    }


    /**
     * The English text with its nested lines indented, as the tests read it.
     */
    public function plain(int $depth = 0): string
    {
        $lines = [str_repeat('  ', $depth) . strtr($this->message, $this->params)];
        foreach ($this->children as $child) {
            $lines[] = $child->plain($depth + 1);
        }

        return implode("\n", $lines);
    }
}
