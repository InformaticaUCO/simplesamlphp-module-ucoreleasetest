<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SimpleSAML\Configuration;

/**
 * Filter classes that run in a simulation but whose output a real login does not repeat.
 */
final readonly class NonReproducible
{
    public const array DEFAULTS = [
        'saml:TransientNameID' => 'A random NameID per login.',
    ];

    public const string CONFIGURED_REASON = 'Not reproducible, by the module configuration.';


    /** @var array<string, string> Reason by canonical filter class */
    private array $reasons;


    /**
     * @param array<string, string> $reasons Reason by filter class, as 'module:Name' or a class name
     */
    public function __construct(array $reasons)
    {
        $canonical = [];
        foreach ($reasons as $class => $reason) {
            $canonical[FilterClass::canonical($class)] ??= $reason;
        }
        $this->reasons = $canonical;
    }


    /**
     * 'nonreproducible.add' extends the defaults; an entry is 'class' or 'class' => 'reason'.
     */
    public static function fromConfiguration(Configuration $config): self
    {
        return new self(SkipList::reasons($config->getOptionalArray('nonreproducible.add', []), self::CONFIGURED_REASON) + self::DEFAULTS);
    }


    public function reasonFor(string $class): ?string
    {
        return $this->reasons[FilterClass::canonical($class)] ?? null;
    }
}
