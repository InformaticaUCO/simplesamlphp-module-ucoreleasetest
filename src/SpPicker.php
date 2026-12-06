<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use Symfony\Component\HttpFoundation\Request;

use function implode;
use function is_string;
use function stripos;
use function trim;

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

        return $options;
    }
}
