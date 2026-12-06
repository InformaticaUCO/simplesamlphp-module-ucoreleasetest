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
        'core:Log' => self::SIDE_EFFECTS,
        'core:StatisticsWithAttributes' => self::SIDE_EFFECTS,
        'ldap:AttributeAddFromLDAP' => self::COLLECTOR,
        'ldap:AttributeAddUsersGroups' => self::COLLECTOR,
        'sqlattribs:SQLAttributes' => self::COLLECTOR,
    ];


    /**
     * @param array<string, string> $reasons Reason by configured filter class
     */
    public function __construct(private array $reasons)
    {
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
        return $this->reasons[$class] ?? null;
    }


    /**
     * @param array<mixed> $entries
     * @return array<string, string>
     */
    private static function reasons(array $entries): array
    {
        $reasons = [];
        foreach ($entries as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $reasons[$value] = self::CONFIGURED_REASON;
            } elseif (is_string($key)) {
                $reasons[$key] = is_string($value) && $value !== '' ? $value : self::CONFIGURED_REASON;
            }
        }

        return $reasons;
    }
}
