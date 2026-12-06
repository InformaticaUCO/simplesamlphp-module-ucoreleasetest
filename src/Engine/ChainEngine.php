<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SimpleSAML\Auth\ProcessingChain;
use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Configuration;
use SimpleSAML\Error\CriticalConfigurationError;
use SimpleSAML\Error\MetadataNotFound;
use SimpleSAML\Metadata\MetaDataStorageHandler;

use function array_key_first;
use function is_array;
use function is_string;
use function sprintf;
use function usort;

/**
 * Builds the authproc chain SimpleSAMLphp builds at login for an SP and runs it on given attributes,
 * with no session, HTTP request or server variables.
 */
final class ChainEngine
{
    private const string IDP_HOSTED = 'saml20-idp-hosted';

    private const string SP_REMOTE = 'saml20-sp-remote';


    public function __construct(
        private readonly Configuration $config,
        private readonly MetaDataStorageHandler $metadata,
        private readonly ?Configuration $moduleConfig = null,
    ) {
    }


    /**
     * @param array<string, mixed> $attributes The user's attributes, as the authsource would give them
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function run(string $spEntityId, array $attributes): ChainResult
    {
        $idpEntityId = (string) array_key_first($this->metadata->getList(self::IDP_HOSTED));
        $idpMetadata = $this->metadata->getMetaData($idpEntityId, self::IDP_HOSTED);
        try {
            $spMetadata = $this->metadata->getMetaData($spEntityId, self::SP_REMOTE);
        } catch (MetadataNotFound) {
            throw new UnknownEntityException(sprintf(
                "The SP '%s' is not in the %s metadata.",
                $spEntityId,
                self::SP_REMOTE,
            ));
        }

        $configured = $this->mergedChain([
            'authproc.idp' => $this->config->getOptionalArray('authproc.idp', []),
            $idpEntityId => $idpMetadata['authproc'] ?? [],
            $spEntityId => $spMetadata['authproc'] ?? [],
        ]);

        $skipList = SkipList::fromConfiguration($this->moduleConfig());
        $entries = [];
        $skipped = [];
        $filters = [];
        foreach ($configured as [$entry, $filterConfig]) {
            $reason = $skipList->reasonFor($entry->class);
            if ($reason !== null) {
                $skipped[] = new SkippedFilter($entry, $reason);
                continue;
            }
            $entries[] = $entry;
            $filters[] = $this->build($entry->priority, $filterConfig);
        }

        $state = [
            'Attributes' => $attributes,
            'Source' => $idpMetadata,
            'Destination' => $spMetadata,
            'ReturnCall' => [self::class, 'neverResumed'],
            ProcessingChain::FILTERS_INDEX => [],
        ];
        foreach ($filters as $filter) {
            if ($filter->checkPrecondition($state) === true) {
                $filter->process($state);
            }
        }

        /** @var array<string, mixed> $released */
        $released = $state['Attributes'];

        return new ChainResult($released, $entries, $skipped);
    }


    private function moduleConfig(): Configuration
    {
        if ($this->moduleConfig !== null) {
            return $this->moduleConfig;
        }
        try {
            return Configuration::getConfig('module_ucoreleasetest.php');
        } catch (CriticalConfigurationError) {
            return Configuration::loadFromArray([]);
        }
    }


    /**
     * The chain runs in place and is never resumed, but SimpleSAMLphp requires a ReturnCall in the state.
     *
     * @param array<string, mixed> $state
     */
    public static function neverResumed(array $state): void
    {
    }


    /**
     * Stable sort by priority, in origin order at equal priority, as ProcessingChain does.
     *
     * @param array<string, mixed> $chains Raw authproc arrays keyed by origin, in origin order
     * @return list<array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry, array<mixed>}>
     */
    private function mergedChain(array $chains): array
    {
        $merged = [];
        foreach ($chains as $origin => $chain) {
            if (!is_array($chain)) {
                continue;
            }
            foreach ($chain as $priority => $filterConfig) {
                if (is_string($filterConfig)) {
                    $filterConfig = ['class' => $filterConfig];
                }
                if (!is_array($filterConfig)) {
                    $filterConfig = [];
                }
                $class = is_string($filterConfig['class'] ?? null) ? $filterConfig['class'] : '';
                $merged[] = [new FilterEntry((string) $origin, (int) $priority, $class), $filterConfig];
            }
        }

        usort($merged, static fn (array $a, array $b): int => $a[0]->priority <=> $b[0]->priority);

        return $merged;
    }


    /**
     * @param array<mixed> $filterConfig
     */
    private function build(int $priority, array $filterConfig): ProcessingFilter
    {
        $state = [ProcessingChain::FILTERS_INDEX => []];

        return ProcessingChain::createAndInsertFilters($state, [$priority => $filterConfig])[0];
    }
}
