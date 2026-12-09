<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use Collator;
use Symfony\Component\HttpFoundation\Request;

use function class_exists;
use function implode;
use function is_string;
use function stripos;
use function strnatcasecmp;
use function trim;
use function usort;

/**
 * The SP options of the picker shared by the module's pages.
 */
final class SpPicker
{
    /**
     * The picker's search term, always from the query so the options stay plain links.
     */
    public static function term(Request $request): string
    {
        $term = $request->query->all()['spq'] ?? '';

        return is_string($term) ? trim($term) : '';
    }


    /**
     * @param array<string, list<string>> $names Each SP entity ID with its display names, as
     *     ChainEngine::serviceProviderNames() gives them
     * @param string $term Search term; the picked SP stays listed whatever it is
     * @return list<array{entityId: string, name: string|null, selected: bool}>
     *     Sorted by display name, or by entity ID when there is none
     */
    public static function options(array $names, string $term = '', ?string $picked = null): array
    {
        $options = [];
        foreach ($names as $entityId => $displayNames) {
            $entityId = (string) $entityId;
            if (
                $term !== ''
                && $entityId !== $picked
                && stripos(implode("\n", [$entityId, ...$displayNames]), $term) === false
            ) {
                continue;
            }
            $options[] = [
                'entityId' => $entityId,
                'name' => $displayNames[0] ?? null,
                'selected' => $entityId === $picked,
            ];
        }
        $compare = self::comparator();
        usort($options, static fn (array $a, array $b): int
            => $compare($a['name'] ?? $a['entityId'], $b['name'] ?? $b['entityId']));

        return $options;
    }


    /**
     * Spanish collation when ext-intl is there, so accented names sort with their letter.
     *
     * @return callable(string, string): int
     */
    private static function comparator(): callable
    {
        if (!class_exists(Collator::class)) {
            return strnatcasecmp(...);
        }
        $collator = new Collator('es_ES');
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);

        return static fn (string $a, string $b): int => (int) $collator->compare($a, $b);
    }
}
