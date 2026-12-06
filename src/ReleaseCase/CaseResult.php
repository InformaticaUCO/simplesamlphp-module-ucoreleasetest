<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\SkippedFilter;
use SimpleSAML\Module\ucoreleasetest\Saml\NameId;

use function array_map;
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
     * @param \SimpleSAML\Module\ucoreleasetest\Saml\NameId|null $nameId What the SP receives, null when the login
     *     stops before the response
     */
    public function __construct(
        public ReleaseCase $case,
        public AttributeDiff $diff,
        public ?ChainResult $chain = null,
        public array $errors = [],
        public ?NameId $nameId = null,
    ) {
    }


    public function passed(): bool
    {
        return $this->errors === [] && $this->diff->isEmpty() && $this->nameIdMatches();
    }


    /**
     * Whether the NameID the case asserts is the one released. A case that asserts none always matches.
     */
    public function nameIdMatches(): bool
    {
        if ($this->case->nameIdFormat === null) {
            return true;
        }

        return $this->nameId !== null
            && $this->nameId->format === $this->case->nameIdFormat
            && ($this->case->nameIdValue === null || $this->nameId->value === $this->case->nameIdValue);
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
        if (!$this->nameIdMatches()) {
            $lines[] = sprintf(
                '  nameId:    expected %s, released %s',
                $this->expectedNameId(),
                $this->nameId === null
                    ? 'none'
                    : sprintf('format %s, value %s', $this->nameId->format, $this->nameId->value),
            );
        }
        foreach ($this->diff->missing as $name => $values) {
            $lines[] = sprintf('  missing:   %s: %s', $name, self::json($values));
            $lines = [...$lines, ...$this->touchedBy($name)];
        }
        foreach ($this->diff->extra as $name => $values) {
            $lines[] = sprintf('  extra:     %s: %s', $name, self::json($values));
            $lines = [...$lines, ...$this->touchedBy($name)];
        }
        foreach ($this->diff->different as $name => $values) {
            $lines[] = sprintf(
                '  different: %s: expected %s, released %s',
                $name,
                self::json($values['expected']),
                self::json($values['released']),
            );
            $lines = [...$lines, ...$this->touchedBy($name)];
        }

        return implode("\n", $lines);
    }


    private function expectedNameId(): string
    {
        return sprintf('format %s', $this->case->nameIdFormat)
            . ($this->case->nameIdValue === null ? '' : sprintf(', value %s', $this->case->nameIdValue));
    }


    /**
     * @return list<string> The filters that touched the attribute, or nothing when none did
     */
    private function touchedBy(string $attribute): array
    {
        $filters = array_map(
            static fn (FilterEntry $filter): string => sprintf('%s at %s', $filter->label(), $filter->origin),
            $this->chain?->touching($attribute) ?? [],
        );

        return $filters === [] ? [] : ['    touched by: ' . implode(', ', $filters)];
    }


    /**
     * One line per filter left out of the simulation, with the reason.
     *
     * @return list<string>
     */
    public function skippedLines(): array
    {
        return array_map(
            static fn (SkippedFilter $skipped): string => sprintf(
                '%s at %s: %s',
                $skipped->filter->label(),
                $skipped->filter->origin,
                $skipped->reason,
            ),
            $this->chain->skipped ?? [],
        );
    }


    /**
     * @param list<mixed> $values
     */
    private static function json(array $values): string
    {
        return (string) json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
