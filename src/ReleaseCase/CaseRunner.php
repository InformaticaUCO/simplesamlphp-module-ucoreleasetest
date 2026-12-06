<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\ReleaseCase;

use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;

use function array_map;
use function array_push;
use function array_unique;
use function array_values;
use function sprintf;

/**
 * Runs release cases through the chain engine of an installation: the seam the PHPUnit base class and the CLI share.
 */
final class CaseRunner
{
    public function __construct(
        private readonly ChainEngine $engine,
    ) {
    }


    /**
     * Loads an installation's `config.php` and module configuration from the configuration directory and its
     * flat-file metadata from the metadata directory, whatever `metadata.sources` says.
     *
     * SimpleSAMLphp keeps its configuration in static state, so this replaces any installation loaded before.
     */
    public static function forInstallation(string $configDir, string $metadataDir): self
    {
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
        Configuration::setConfigDir($configDir);

        $config = Configuration::getConfig()->toArray();
        $config['metadata.sources'] = [['type' => 'flatfile', 'directory' => $metadataDir]];
        Configuration::setPreLoadedConfig(Configuration::loadFromArray($config, "$configDir/config.php"));

        return new self(new ChainEngine(
            Configuration::getInstance(),
            MetaDataStorageHandler::getMetadataHandler(),
            Configuration::getOptionalConfig('module_ucoreleasetest.php'),
        ));
    }


    /**
     * Builds the chain of every SP in the metadata, with or without cases, and reports every load, precondition
     * and name error, without running any filter.
     */
    public function loadCheck(bool $requireNames = false): LoadCheckResult
    {
        $errors = array_map(
            static fn (FilterError $error): string => 'name: ' . $error->message,
            $this->engine->checkNameOrigins(),
        );
        $warnings = [];
        foreach ($this->engine->checkAll($requireNames) as $check) {
            foreach ($check->errors as $error) {
                $errors[] = $error->stage === FilterError::NAME
                    ? 'name: ' . $error->message
                    : sprintf(
                        '%s %s at %s: %s',
                        $error->stage,
                        $error->filter->label(),
                        $error->filter->origin,
                        $error->message,
                    );
            }
            array_push($warnings, ...$check->warnings);
        }

        return new LoadCheckResult(array_values(array_unique($errors)), array_values(array_unique($warnings)));
    }


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseResult> One per case, in CaseFile::casesIn order
     * @throws \SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException
     */
    public function runPath(string $casesPath): array
    {
        return array_map($this->run(...), CaseFile::casesIn($casesPath));
    }


    public function run(ReleaseCase $case): CaseResult
    {
        try {
            $chain = $this->engine->run($case->spEntityId, $case->attributes);
        } catch (UnknownEntityException $e) {
            return new CaseResult($case, new AttributeDiff(), null, [$e->getMessage()]);
        }

        $errors = [];
        foreach ($chain->errors as $error) {
            $errors[] = sprintf(
                '%s %s at %s: %s',
                $error->stage,
                $error->filter->label(),
                $error->filter->origin,
                $error->message,
            );
        }
        foreach ($chain->trace as $entry) {
            if ($entry->status === FilterStatus::Denied) {
                $errors[] = sprintf('denied by %s at %s', $entry->filter->label(), $entry->filter->origin);
            }
        }

        return new CaseResult($case, AttributeDiff::between(
            $case->expected,
            $chain->attributes,
            $case->absent,
            $case->subset,
            $case->ordered,
        ), $chain, $errors);
    }
}
