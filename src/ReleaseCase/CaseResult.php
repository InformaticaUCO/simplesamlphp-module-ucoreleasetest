<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;

use function implode;
use function json_encode;
use function sprintf;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final readonly class CaseResult
{
    /**
     * @param \SimpleSAML\Module\ucoreleasetest\Engine\ChainResult|null $chain Null when the chain could not be built
     * @param list<string> $errors Why the chain could not be built or run, one line each
     */
    public function __construct(
        public ReleaseCase $case,
        public AttributeDiff $diff,
        public ?ChainResult $chain = null,
        public array $errors = [],
    ) {
    }


    public function passed(): bool
    {
        return $this->errors === [] && $this->diff->isEmpty();
    }


    /**
     * The case label followed by one line per error and per missing, extra and different attribute.
     */
    public function failureMessage(): string
    {
        $lines = [$this->case->label()];
        if ($this->case->description !== null) {
            $lines[] = "  description: {$this->case->description}";
        }
        foreach ($this->errors as $error) {
            $lines[] = "  error:     $error";
        }
        foreach ($this->diff->missing as $name => $values) {
            $lines[] = sprintf('  missing:   %s: %s', $name, self::json($values));
        }
        foreach ($this->diff->extra as $name => $values) {
            $lines[] = sprintf('  extra:     %s: %s', $name, self::json($values));
        }
        foreach ($this->diff->different as $name => $values) {
            $lines[] = sprintf(
                '  different: %s: expected %s, released %s',
                $name,
                self::json($values['expected']),
                self::json($values['released']),
            );
        }

        return implode("\n", $lines);
    }


    /**
     * @param list<mixed> $values
     */
    private static function json(array $values): string
    {
        return (string) json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
