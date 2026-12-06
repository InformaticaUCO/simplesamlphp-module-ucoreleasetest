<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Saml;

use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Utils\Random;

use function array_key_exists;
use function array_values;
use function is_array;
use function is_string;

/**
 * The NameID SimpleSAMLphp's SAML 2 IdP would send an SP after the chain, for a plain AuthnRequest with no
 * NameIDPolicy. It follows generateNameId of SimpleSAML\Module\saml\IdP\SAML2, which is private.
 */
final readonly class NameId
{
    public const string TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';

    public const string FROM_SP = 'sp';

    public const string FROM_IDP = 'idp';

    public const string FROM_DEFAULT = 'default';


    /**
     * @param string $format The format sent
     * @param string $requested The format the metadata asks for, which is transient when no filter produced it
     * @param string $origin Where the requested format comes from: one of the FROM_ constants
     * @param bool $reproducible Whether a real login sends the same value
     */
    private function __construct(
        public string $format,
        public string $value,
        public string $requested,
        public string $origin,
        public ?FilterEntry $producer,
        public bool $reproducible,
    ) {
    }


    /**
     * @param array<mixed> $idpMetadata
     * @param array<mixed> $spMetadata
     * @return self|null Null when the login stops before the response: denied, failed or not run
     */
    public static function decide(array $idpMetadata, array $spMetadata, ChainResult $result): ?self
    {
        if (!$result->chainRan || $result->denied()) {
            return null;
        }
        foreach ($result->trace as $entry) {
            if ($entry->status === FilterStatus::Failed) {
                return null;
            }
        }

        [$requested, $origin] = match (true) {
            ($sp = self::firstFormat($spMetadata)) !== null => [$sp, self::FROM_SP],
            ($idp = self::firstFormat($idpMetadata)) !== null => [$idp, self::FROM_IDP],
            default => [self::TRANSIENT, self::FROM_DEFAULT],
        };

        if (array_key_exists($requested, $result->nameIds)) {
            return new self(
                $requested,
                $result->nameIds[$requested],
                $requested,
                $origin,
                $result->nameIdProducer($requested),
                self::reproducible($result, $requested),
            );
        }

        return new self(self::TRANSIENT, (new Random())->generateID(), $requested, $origin, null, false);
    }


    /**
     * Whether a real login sends the same value as the chain left for the format: not transient, and not set
     * by a step that is not reproducible.
     */
    public static function reproducible(ChainResult $result, string $format): bool
    {
        return $format !== self::TRANSIENT && $result->nameIdStep($format)?->unreproducible === null;
    }


    /**
     * @param array<mixed> $metadata
     */
    private static function firstFormat(array $metadata): ?string
    {
        $formats = $metadata['NameIDFormat'] ?? null;
        if (is_string($formats)) {
            return $formats;
        }
        $first = is_array($formats) ? array_values($formats)[0] ?? null : null;

        return is_string($first) ? $first : null;
    }
}
