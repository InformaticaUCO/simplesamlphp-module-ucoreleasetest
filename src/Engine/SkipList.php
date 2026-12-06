<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SimpleSAML\Configuration;

use function is_int;
use function is_string;

/**
 * Filter classes the engine never builds or runs: they redirect, end the process or touch real systems.
 */
final readonly class SkipList
{
    public const string CONFIGURED_REASON = 'Skipped by the module configuration.';

    private const string INTERACTIVE = 'Interactive: it redirects the user, so it cannot run in a simulation.';

    private const string SIDE_EFFECTS = 'It writes logs or statistics, which a simulation must not do.';

    private const string COLLECTOR = 'It queries an external system, which a simulation must not do.';

    public const array DEFAULTS = [
        'consent:Consent' => self::INTERACTIVE,
        'preprodwarning:Warning' => self::INTERACTIVE,
        'privacyidea:PrivacyideaAuthProc' => self::INTERACTIVE,
        'core:AttributeDump' => self::SIDE_EFFECTS,
        'core:Log' => self::SIDE_EFFECTS,
        'statistics:StatisticsWithAttributes' => self::SIDE_EFFECTS,
        'ldap:AttributeAddFromLDAP' => self::COLLECTOR,
        'ldap:AttributeAddUsersGroups' => self::COLLECTOR,
        'saml:SQLPersistentNameID' => self::COLLECTOR,
        'sqlattribs:SQLAttributes' => self::COLLECTOR,
    ];


    /** @var array<string, string> Reason by canonical filter class */
    private array $reasons;


    /**
     * @param array<string, string> $reasons Reason by filter class, as 'module:Name' or a class name; when two
     *                                       spellings name the same class, the first one wins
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
     * 'skip' replaces the default list and 'skip.add' extends whichever list is in force. In both, an entry is
     * either 'class' or 'class' => 'reason'.
     */
    public static function fromConfiguration(Configuration $config): self
    {
        $replacement = $config->getOptionalArray('skip', null);
        $reasons = $replacement === null ? self::DEFAULTS : self::reasons($replacement);

        return new self(self::reasons($config->getOptionalArray('skip.add', [])) + $reasons);
    }


    public function reasonFor(string $class): ?string
    {
        return $this->reasons[FilterClass::canonical($class)] ?? null;
    }


    /**
     * @param array<mixed> $entries
     * @param string $default The reason of an entry given without one
     * @return array<string, string>
     */
    public static function reasons(array $entries, string $default = self::CONFIGURED_REASON): array
    {
        $reasons = [];
        foreach ($entries as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $reasons[$value] = $default;
            } elseif (is_string($key)) {
                $reasons[$key] = is_string($value) && $value !== '' ? $value : $default;
            }
        }

        return $reasons;
    }
}
