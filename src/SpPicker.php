<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use function implode;
use function stripos;

/**
 * The SP options of the picker shared by the module's pages.
 */
final class SpPicker
{
    /**
     * @param array<string, list<string>> $names Each SP entity ID with its display names, as
     *     ChainEngine::serviceProviderNames() gives them
     * @param string $term Search term; the picked SP stays listed whatever it is
     * @return list<array{entityId: string, label: string}>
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
                'label' => isset($displayNames[0]) ? $displayNames[0] . ' (' . $entityId . ')' : $entityId,
            ];
        }

        return $options;
    }
}
