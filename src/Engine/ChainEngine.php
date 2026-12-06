<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use ParseError;
use SAML2\XML\saml\NameID;
use SimpleSAML\Auth\ProcessingChain;
use SimpleSAML\Auth\ProcessingFilter;
use SimpleSAML\Configuration;
use SimpleSAML\Error\MetadataNotFound;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\authorize\Auth\Process\Authorize;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;
use Throwable;

use function array_diff_assoc;
use function array_filter;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_replace;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function ksort;
use function method_exists;
use function min;
use function sprintf;
use function token_get_all;
use function usort;

use const TOKEN_PARSE;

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
        private readonly ?bool $supportsFilterName = null,
    ) {
    }


    /**
     * @param array<string, mixed> $attributes The user's attributes, as the authsource would give them
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function run(string $spEntityId, array $attributes): ChainResult
    {
        $nameErrors = [];
        [$idpMetadata, $spMetadata, $configured] = $this->configure($spEntityId, $nameErrors);

        return $this->simulate($configured, $attributes, $idpMetadata, $spMetadata, $nameErrors);
    }


    /**
     * Runs one filter on its own, built and run as in a chain: same builder, skip list and error handling.
     * It sees the SP's metadata, but not the rest of the chain.
     *
     * @param array<mixed> $filterConfig The filter as written in an authproc array, class included
     * @param array<string, mixed> $attributes The user's attributes
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function runFilter(
        string $spEntityId,
        array $filterConfig,
        array $attributes,
        ?FilterEntry $entry = null,
    ): ChainResult {
        $idpMetadata = $this->metadata->getMetaData($this->idpEntityId(), self::IDP_HOSTED);
        $spMetadata = $this->spMetadata($spEntityId);
        $class = is_string($filterConfig['class'] ?? null) ? $filterConfig['class'] : '';
        $entry ??= new FilterEntry('', 0, $class);

        return $this->simulate([[$entry, $filterConfig]], $attributes, $idpMetadata, $spMetadata, []);
    }


    /**
     * @param list<array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry, array<mixed>}> $configured
     * @param array<string, mixed> $attributes
     * @param array<mixed> $idpMetadata
     * @param array<mixed> $spMetadata
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $nameErrors
     */
    private function simulate(
        array $configured,
        array $attributes,
        array $idpMetadata,
        array $spMetadata,
        array $nameErrors,
    ): ChainResult {
        $skipList = SkipList::fromConfiguration($this->moduleConfig());
        $nonReproducible = NonReproducible::fromConfiguration($this->moduleConfig());
        $entries = [];
        $skipped = [];
        $filters = [];
        $errors = [];
        $limits = [];
        foreach ($configured as [$entry, $filterConfig]) {
            $limits[$entry->id()] = LimitSource::of($filterConfig, $idpMetadata, $spMetadata);
            $reason = $skipList->reasonFor($entry->class);
            if ($reason !== null) {
                $skipped[] = new SkippedFilter($entry, $reason);
                $filters[] = [$entry, $reason];
                continue;
            }
            $entries[] = $entry;
            try {
                $filter = $this->build($entry->priority, $filterConfig);
                if ($filter::class === Authorize::class) {
                    $filter = $this->build(
                        $entry->priority,
                        array_replace($filterConfig, ['class' => SimulatedAuthorize::class]),
                    );
                }
                $filters[] = [$entry, $filter];
            } catch (Throwable $e) {
                $errors[] = new FilterError($entry, FilterError::LOAD, $e->getMessage());
            }
        }

        if ($errors !== []) {
            return new ChainResult($attributes, $entries, [], [...$nameErrors, ...$errors], false, $skipped);
        }

        $state = LoginState::build(
            $this->idpEntityId(),
            $idpMetadata,
            $spMetadata,
            $attributes,
            [self::class, 'neverResumed'],
        );
        $trace = [];
        $denial = null;
        foreach ($filters as [$entry, $filter]) {
            $stage = FilterError::PRECONDITION;
            /** @var array<string, mixed> $received */
            $received = $state['Attributes'];
            $nameIdsBefore = self::nameIdsOf($state);
            if (is_string($filter)) {
                $trace[] = new TraceEntry($entry, FilterStatus::Skipped, $received, reason: $filter);
                continue;
            }
            $status = FilterStatus::PreconditionFalse;
            try {
                if ($filter->checkPrecondition($state) === true) {
                    $stage = FilterError::RUN;
                    $filter->process($state);
                    $status = FilterStatus::Ran;
                }
            } catch (AccessDenied $e) {
                $denial = $e;
                $trace[] = new TraceEntry($entry, FilterStatus::Denied, $received);
                break;
            } catch (Throwable $e) {
                $errors[] = new FilterError($entry, $stage, $e->getMessage(), $received);
                $trace[] = new TraceEntry($entry, FilterStatus::Failed, $received);
                break;
            }
            $trace[] = $this->traceEntry(
                $entry,
                $status,
                $received,
                $state['Attributes'],
                $limits[$entry->id()] ?? null,
                $status === FilterStatus::Ran ? $nonReproducible->reasonFor($entry->class) : null,
                array_diff_assoc(self::nameIdsOf($state), $nameIdsBefore),
            );
        }

        /** @var array<string, mixed> $released A denied login sends the SP nothing */
        $released = $denial === null ? $state['Attributes'] : [];

        return new ChainResult(
            $released,
            $entries,
            $trace,
            [...$nameErrors, ...$errors],
            true,
            $skipped,
            $this->authorizations($filters, $trace, $denial),
            self::nameIdsOf($state),
        );
    }


    /**
     * The NameID values the state holds, by format: NameID objects, or the arrays of older filters.
     *
     * @param array<mixed> $state
     * @return array<string, string>
     */
    private static function nameIdsOf(array $state): array
    {
        $nameIds = [];
        foreach (is_array($state['saml:NameID'] ?? null) ? $state['saml:NameID'] : [] as $format => $nameId) {
            $value = match (true) {
                $nameId instanceof NameID => $nameId->getValue(),
                is_array($nameId) => $nameId['Value'] ?? null,
                default => $nameId,
            };
            if (is_string($value)) {
                $nameIds[(string) $format] = $value;
            }
        }

        return $nameIds;
    }


    /**
     * @param list<array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry, \SimpleSAML\Auth\ProcessingFilter|string}> $filters
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry> $trace
     * @return list<\SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeCheck>
     */
    private function authorizations(array $filters, array $trace, ?AccessDenied $denial): array
    {
        $checks = [];
        foreach ($filters as [$entry, $filter]) {
            if (!$filter instanceof SimulatedAuthorize) {
                continue;
            }
            $status = null;
            foreach ($trace as $traced) {
                if ($traced->filter === $entry) {
                    $status = $traced->status;
                }
            }
            $checks[] = new AuthorizeCheck(
                $entry,
                $filter->rules(),
                $filter->denies(),
                $filter->usesRegex(),
                $filter->spEntityIds(),
                match ($status) {
                    FilterStatus::Ran => AuthorizeOutcome::Allowed,
                    FilterStatus::Denied => AuthorizeOutcome::Denied,
                    FilterStatus::PreconditionFalse => AuthorizeOutcome::PreconditionFalse,
                    default => AuthorizeOutcome::NotRun,
                },
                $status === FilterStatus::Denied ? $denial->failedAttributes ?? [] : [],
            );
        }

        return $checks;
    }


    /**
     * The metadata of the hosted IdP and of the SP, which decide how the attributes are encoded.
     *
     * @return array{array<mixed>, array<mixed>}
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function metadataFor(string $spEntityId): array
    {
        return [
            $this->metadata->getMetaData($this->idpEntityId(), self::IDP_HOSTED),
            $this->spMetadata($spEntityId),
        ];
    }


    /**
     * The chain of an SP, or the config and IdP part of every chain when $spEntityId is null, loading each filter to find the ones that fail, without running them.
     *
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function describe(?string $spEntityId): ChainDescription
    {
        $idpEntityId = $this->idpEntityId();
        $idpMetadata = $this->metadata->getMetaData($idpEntityId, self::IDP_HOSTED);
        $chains = [
            'authproc.idp' => $this->config->getOptionalArray('authproc.idp', []),
            $idpEntityId => $idpMetadata['authproc'] ?? [],
        ];
        $spMetadata = $spEntityId === null ? null : $this->spMetadata($spEntityId);
        if ($spEntityId !== null) {
            $chains[$spEntityId] = $spMetadata['authproc'] ?? [];
        }

        $errors = [];
        $filters = [];
        $skipList = SkipList::fromConfiguration($this->moduleConfig());
        foreach ($this->mergedChain($errors, $chains) as [$entry, $filterConfig]) {
            $skipReason = $skipList->reasonFor($entry->class);
            $loadError = null;
            if ($skipReason === null) {
                try {
                    $this->build($entry->priority, $filterConfig);
                } catch (Throwable $e) {
                    $loadError = $e->getMessage();
                }
            }
            $filters[] = new DescribedFilter(
                $entry,
                $filterConfig,
                $skipReason,
                $loadError,
                LimitSource::of($filterConfig, $idpMetadata, $spMetadata),
            );
        }

        return new ChainDescription($idpEntityId, $filters, $errors);
    }


    /**
     * @return list<string> The entity IDs of the SPs in the metadata
     */
    public function serviceProviders(): array
    {
        return array_map('strval', array_keys($this->metadata->getList(self::SP_REMOTE)));
    }


    /**
     * @return array<string, list<string>> Each SP entity ID with its display names, English first
     */
    public function serviceProviderNames(): array
    {
        $names = [];
        foreach ($this->metadata->getList(self::SP_REMOTE) as $entityId => $metadata) {
            $found = [];
            foreach ([$metadata['name'] ?? null, $metadata['UIInfo']['DisplayName'] ?? null] as $source) {
                if (is_string($source)) {
                    $found[] = $source;
                } elseif (is_array($source)) {
                    ksort($source);
                    // English first: it is the one shown
                    $source = ['en' => $source['en'] ?? null] + $source;
                    $found = [...$found, ...array_filter($source, is_string(...))];
                }
            }
            $names[(string) $entityId] = array_values(array_unique($found));
        }

        return $names;
    }


    private function idpEntityId(): string
    {
        return (string) array_key_first($this->metadata->getList(self::IDP_HOSTED));
    }


    /**
     * The checks of the load phase for one SP: every filter is built, every `%precondition` is parsed, names are
     * checked. Nothing is run.
     *
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException When the SP is not in the metadata
     */
    public function check(string $spEntityId, bool $requireNames = false): ChainCheck
    {
        $errors = [];
        $configured = $this->configure($spEntityId, $errors)[2];

        $skipList = SkipList::fromConfiguration($this->moduleConfig());
        $warnings = [];
        $namedAt = [];
        foreach ($configured as [$entry, $filterConfig]) {
            if ($entry->name === null) {
                if ($requireNames) {
                    $errors[] = new FilterError(
                        $entry,
                        FilterError::NAME,
                        sprintf('The filter %s at %s has no name.', $entry->label(), $entry->origin),
                    );
                }
            } else {
                $namedAt[$entry->name][] = sprintf('%s at priority %d', $entry->origin, $entry->priority);
            }
            $precondition = $filterConfig['%precondition'] ?? null;
            if (is_string($precondition)) {
                try {
                    $tokens = token_get_all('<?php ' . $precondition, TOKEN_PARSE);
                } catch (ParseError $e) {
                    $errors[] = new FilterError($entry, FilterError::PRECONDITION, $e->getMessage());
                }
            }
            if ($skipList->reasonFor($entry->class) !== null) {
                continue;
            }
            try {
                $this->build($entry->priority, $filterConfig);
            } catch (Throwable $e) {
                $errors[] = new FilterError($entry, FilterError::LOAD, $e->getMessage());
            }
        }
        foreach ($namedAt as $name => $places) {
            if (count($places) > 1) {
                $warnings[] = sprintf(
                    "The name '%s' is used by %d filters: %s.",
                    $name,
                    count($places),
                    implode(', ', $places),
                );
            }
        }

        return new ChainCheck($spEntityId, $errors, $warnings);
    }


    /**
     * The check of every SP in the metadata, not only those with cases.
     *
     * @return list<\SimpleSAML\Module\ucoreleasetest\Engine\ChainCheck>
     */
    public function checkAll(bool $requireNames = false): array
    {
        return array_map(
            fn (string $spEntityId): ChainCheck => $this->check($spEntityId, $requireNames),
            array_map('strval', array_keys($this->metadata->getList(self::SP_REMOTE))),
        );
    }


    /**
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $nameErrors Name errors are appended here
     * @return array{
     *     array<string, mixed>,
     *     array<string, mixed>,
     *     list<array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry, array<mixed>}>
     * } The hosted IdP metadata, the SP metadata and the configured chain
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException
     */
    private function configure(string $spEntityId, array &$nameErrors): array
    {
        $idpEntityId = $this->idpEntityId();
        $idpMetadata = $this->metadata->getMetaData($idpEntityId, self::IDP_HOSTED);
        $spMetadata = $this->spMetadata($spEntityId);

        $configured = $this->mergedChain($nameErrors, [
            'authproc.idp' => $this->config->getOptionalArray('authproc.idp', []),
            $idpEntityId => $idpMetadata['authproc'] ?? [],
            $spEntityId => $spMetadata['authproc'] ?? [],
        ]);

        return [$idpMetadata, $spMetadata, $configured];
    }


    /**
     * @return array<mixed>
     * @throws \SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException
     */
    private function spMetadata(string $spEntityId): array
    {
        try {
            return $this->metadata->getMetaData($spEntityId, self::SP_REMOTE);
        } catch (MetadataNotFound) {
            throw new UnknownEntityException(sprintf(
                "The SP '%s' is not in the %s metadata.",
                $spEntityId,
                self::SP_REMOTE,
            ));
        }
    }


    private function moduleConfig(): Configuration
    {
        return $this->moduleConfig ?? ModuleConfig::load();
    }


    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, string> $nameIds
     */
    private function traceEntry(
        FilterEntry $filter,
        FilterStatus $status,
        array $before,
        array $after,
        ?LimitSource $limit,
        ?string $unreproducible = null,
        array $nameIds = [],
    ): TraceEntry {
        $added = [];
        $changed = [];
        $removed = [];
        foreach (array_keys($before + $after) as $name) {
            $old = array_values((array) ($before[$name] ?? []));
            $new = array_values((array) ($after[$name] ?? []));
            $gone = array_values(array_filter($old, static fn (mixed $v): bool => !in_array($v, $new, true)));
            $came = array_values(array_filter($new, static fn (mixed $v): bool => !in_array($v, $old, true)));
            $paired = min(count($gone), count($came));
            for ($i = 0; $i < $paired; $i++) {
                $changed[$name][] = ['from' => $gone[$i], 'to' => $came[$i]];
            }
            if (count($gone) > $paired) {
                $removed[$name] = array_slice($gone, $paired);
            }
            if (count($came) > $paired) {
                $added[$name] = array_slice($came, $paired);
            }
        }

        return new TraceEntry(
            $filter,
            $status,
            $after,
            $added,
            $changed,
            $removed,
            limit: $limit,
            unreproducible: $unreproducible,
            nameIds: $nameIds,
        );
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
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors Name errors are appended here
     * @param array<string, mixed> $chains Raw authproc arrays keyed by origin, in origin order
     * @return list<array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry, array<mixed>}>
     */
    private function mergedChain(array &$errors, array $chains): array
    {
        $supported = $this->supportsFilterName ?? method_exists(ProcessingFilter::class, 'getFilterName');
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
                $name = $this->resolveName($errors, (string) $origin, (int) $priority, $class, $filterConfig, $supported);
                $merged[] = [
                    new FilterEntry((string) $origin, (int) $priority, $class, $name),
                    $filterConfig,
                ];
            }
        }

        usort($merged, static fn (array $a, array $b): int => $a[0]->priority <=> $b[0]->priority);

        return $merged;
    }


    /**
     * `%name` when SimpleSAMLphp supports it, else unnamed.
     *
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\FilterError> $errors
     * @param array<mixed> $filterConfig
     */
    private function resolveName(
        array &$errors,
        string $origin,
        int $priority,
        string $class,
        array $filterConfig,
        bool $supported,
    ): ?string {
        if (!array_key_exists('%name', $filterConfig)) {
            return null;
        }
        if ($supported && is_string($filterConfig['%name'])) {
            return $filterConfig['%name'];
        }
        $errors[] = new FilterError(
            new FilterEntry($origin, $priority, $class),
            FilterError::NAME,
            sprintf(
                "The filter %s at priority %d (%s) has '%%name', but this SimpleSAMLphp does not support it: "
                . "%s would release it as an attribute.",
                $origin,
                $priority,
                $class,
                $class,
            ),
        );

        return null;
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
