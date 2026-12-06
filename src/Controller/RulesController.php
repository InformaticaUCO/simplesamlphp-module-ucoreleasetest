<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Controller;

use SimpleSAML\Configuration;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\AccessGuard;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;
use SimpleSAML\Module\ucoreleasetest\RulesView\Renderers;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_map;
use function implode;
use function is_string;
use function stripos;
use function trim;

/**
 * Admin page listing the authproc chain, for the config and IdP filters or for a chosen SP.
 */
final class RulesController
{
    private Configuration $config;

    private Utils\Auth $authUtils;

    private Menu $menu;

    private Configuration $moduleConfig;

    private AccessGuard $guard;


    /**
     * @param array<string, mixed>|null $moduleConfig An array, not a Configuration: SimpleSAMLphp autowires
     *     every Configuration argument with config.php
     */
    public function __construct(
        ?Configuration $config = null,
        ?Utils\Auth $authUtils = null,
        ?Menu $menu = null,
        ?array $moduleConfig = null,
    ) {
        $this->config = $config ?? Configuration::getInstance();
        $this->authUtils = $authUtils ?? new Utils\Auth();
        $this->menu = $menu ?? new Menu();
        $this->moduleConfig = $moduleConfig === null
            ? ModuleConfig::load()
            : Configuration::loadFromArray($moduleConfig);
        $this->guard = new AccessGuard($this->moduleConfig);
    }


    public function index(Request $request): Response
    {
        $denied = $this->guard->check($request);
        if ($denied !== null) {
            return $denied;
        }

        // Before the login, so a disabled page does not reveal it exists
        if (
            !$this->moduleConfig->getOptionalBoolean('enabled', true)
            || !$this->moduleConfig->getOptionalBoolean('rules.enabled', true)
        ) {
            throw new NotFound();
        }
        $this->authUtils->requireAdmin();

        $sp = $request->query->all()['sp'] ?? '';
        $sp = is_string($sp) && $sp !== '' ? $sp : null;

        $engine = new ChainEngine($this->config, MetaDataStorageHandler::getMetadataHandler(), $this->moduleConfig);
        try {
            $description = $engine->describe($sp);
        } catch (UnknownEntityException $e) {
            throw new NotFound($e->getMessage());
        }

        $nameCounts = [];
        foreach ($description->filters as $described) {
            if ($described->filter->name !== null) {
                $nameCounts[$described->filter->name] = ($nameCounts[$described->filter->name] ?? 0) + 1;
            }
        }

        $term = $this->term($request, 'q');
        $filters = [];
        foreach ($description->filters as $described) {
            $entry = $described->filter;
            // Masked once, so a renderer cannot put a secret into a sentence
            $config = RawConfig::mask($described->config);
            $precondition = $config['%precondition'] ?? null;
            $filter = [
                'priority' => $entry->priority,
                'label' => $entry->label(),
                'class' => $entry->class,
                'origin' => $entry->origin,
                'originKind' => match ($entry->origin) {
                    'authproc.idp' => 'config',
                    $description->idpEntityId => 'idp',
                    default => 'sp',
                },
                'sentences' => Renderers::render($entry->class, $config),
                'unnamed' => $entry->name === null,
                'duplicate' => $entry->name !== null && $nameCounts[$entry->name] > 1,
                'loadError' => $described->loadError,
                'skipReason' => $described->skipReason,
                'precondition' => is_string($precondition) ? $precondition : null,
                'config' => RawConfig::render($config),
            ];
            if ($term !== '' && !$this->matches($filter, $term)) {
                continue;
            }
            $filters[] = $filter;
        }

        $t = new Template($this->config, 'ucoreleasetest:rules.twig');
        // For the admin menu include
        $t->addTemplatesFromModule('admin');
        $t->data['filters'] = $filters;
        $t->data['nameErrors'] = array_map(static fn (FilterError $e): string => $e->message, $description->errors);
        $t->data['sps'] = $this->pickerOptions($engine->serviceProviderNames(), $this->term($request, 'spq'), $sp);
        $t->data['sp'] = $sp;
        $t->data['q'] = $term;
        $t->data['spq'] = $this->term($request, 'spq');

        $this->menu->addOption('logout', $this->authUtils->getAdminLogoutURL(), Translate::noop('Log out'));
        $template = $this->menu->insert($t);
        $template->getLocalization()->addModuleDomain('ucoreleasetest');

        return $template;
    }


    private function term(Request $request, string $key): string
    {
        $value = $request->query->all()[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }


    /**
     * @param array{label: string, class: string, config: string} $filter
     */
    private function matches(array $filter, string $term): bool
    {
        // The masked text, so a secret cannot be found by searching for it
        return stripos($filter['label'] . "\n" . $filter['class'] . "\n" . $filter['config'], $term) !== false;
    }


    /**
     * @param array<string, list<string>> $names
     * @return list<array{entityId: string, label: string}>
     */
    private function pickerOptions(array $names, string $term, ?string $picked): array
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
