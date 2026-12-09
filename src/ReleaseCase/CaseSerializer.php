<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use stdClass;
use Symfony\Component\Yaml\Yaml;

use function array_map;

/**
 * Writes release cases as the YAML that CaseFile reads: the one serializer of the case format.
 */
final class CaseSerializer
{
    private const int INLINE_FROM_DEPTH = 4;


    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase> $cases
     */
    public static function toYaml(array $cases): string
    {
        $entries = [];
        foreach ($cases as $case) {
            $entry = [];
            if ($case->description !== null) {
                $entry['description'] = $case->description;
            }
            $entry['sp'] = $case->spEntityId;
            if ($case->requesterIds !== []) {
                $entry['requesterId'] = $case->requesterIds;
            }
            $entry['attributes'] = self::attributes($case->attributes);
            $entry['expected'] = self::attributes($case->expected);
            if ($case->absent !== []) {
                $entry['absent'] = $case->absent;
            }
            if ($case->subset) {
                $entry['mode'] = 'subset';
            }
            if ($case->ordered) {
                $entry['ordered'] = true;
            }
            $entries[$case->name] = $entry;
        }

        return Yaml::dump(
            ['cases' => $entries === [] ? new stdClass() : $entries],
            self::INLINE_FROM_DEPTH,
            2,
            Yaml::DUMP_OBJECT_AS_MAP,
        );
    }


    /**
     * @param array<string, list<mixed>> $attributes
     * @return array<string, list<string>>|\stdClass
     */
    private static function attributes(array $attributes): array|stdClass
    {
        if ($attributes === []) {
            return new stdClass();
        }

        return array_map(
            static fn (array $values): array => array_map(strval(...), $values),
            $attributes,
        );
    }
}
