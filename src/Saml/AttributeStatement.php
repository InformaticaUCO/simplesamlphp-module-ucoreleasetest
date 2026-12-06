<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Saml;

use InvalidArgumentException;

use function array_merge;
use function base64_encode;
use function is_array;
use function is_string;
use function var_export;

/**
 * The attribute statement SimpleSAMLphp's SAML 2 IdP would build for an SP, without signing or sending it.
 * It follows SimpleSAML\Module\saml\IdP\SAML2, whose helpers are private, on values already turned into strings.
 */
final readonly class AttributeStatement
{
    private const string NAME_FORMAT_URI = 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri';


    /**
     * @param array<string, list<string>> $attributes
     * @param array<string, string> $encodings The encoding applied to each attribute
     */
    private function __construct(
        public string $nameFormat,
        public array $attributes,
        public array $encodings,
        public bool $included,
    ) {
    }


    /**
     * @param array<mixed> $idpMetadata
     * @param array<mixed> $spMetadata
     * @param array<string, list<string>> $attributes The released attributes, as strings
     * @throws \InvalidArgumentException For an encoding the IdP does not support
     */
    public static function build(array $idpMetadata, array $spMetadata, array $attributes): self
    {
        $nameFormat = self::nameFormat($idpMetadata, $spMetadata);
        if (($spMetadata['simplesaml.attributes'] ?? true) === false) {
            return new self($nameFormat, [], [], false);
        }

        // The SP's encodings win over the IdP's
        $configured = array_merge(self::encodingsOf($idpMetadata), self::encodingsOf($spMetadata));
        $encoded = [];
        $encodings = [];
        foreach ($attributes as $name => $values) {
            $encoding = $configured[$name] ?? 'string';
            $encodings[$name] = $encoding;
            $encoded[$name] = [];
            foreach ($values as $value) {
                $encoded[$name][] = match ($encoding) {
                    'string', 'raw' => $value,
                    'base64' => base64_encode($value),
                    default => throw new InvalidArgumentException(
                        'Invalid encoding for attribute ' . var_export($name, true)
                        . ': ' . var_export($encoding, true),
                    ),
                };
            }
        }

        return new self($nameFormat, $encoded, $encodings, true);
    }


    /**
     * @param array<mixed> $idpMetadata
     * @param array<mixed> $spMetadata
     */
    private static function nameFormat(array $idpMetadata, array $spMetadata): string
    {
        foreach ([$spMetadata, $idpMetadata] as $metadata) {
            foreach (['attributes.NameFormat', 'AttributeNameFormat'] as $key) {
                if (is_string($metadata[$key] ?? null)) {
                    return $metadata[$key];
                }
            }
        }

        return self::NAME_FORMAT_URI;
    }


    /**
     * @param array<mixed> $metadata
     * @return array<string, string>
     */
    private static function encodingsOf(array $metadata): array
    {
        $configured = $metadata['attributeencodings'] ?? null;
        $encodings = [];
        foreach (is_array($configured) ? $configured : [] as $name => $encoding) {
            if (is_string($encoding)) {
                $encodings[(string) $name] = $encoding;
            }
        }

        return $encodings;
    }
}
