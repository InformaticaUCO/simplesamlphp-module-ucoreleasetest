<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Controller;

use SimpleSAML\Configuration;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_map;
use function is_string;

/**
 * Admin page listing the authproc chain, for the config and IdP filters or for a chosen SP.
 */
final class RulesController
{
    private Configuration $config;

    private Utils\Auth $authUtils;

    private Menu $menu;

    private Configuration $moduleConfig;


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
    }


    public function index(Request $request): Response
    {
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

        $filters = [];
        foreach ($description->filters as $described) {
            $entry = $described->filter;
            $precondition = $described->config['%precondition'] ?? null;
            $filters[] = [
                'priority' => $entry->priority,
                'label' => $entry->label(),
                'class' => $entry->class,
                'origin' => $entry->origin,
                'originKind' => match ($entry->origin) {
                    'authproc.idp' => 'config',
                    $description->idpEntityId => 'idp',
                    default => 'sp',
                },
                'unnamed' => $entry->name === null,
                'duplicate' => $entry->name !== null && $nameCounts[$entry->name] > 1,
                'loadError' => $described->loadError,
                'skipReason' => $described->skipReason,
                'precondition' => is_string($precondition) ? $precondition : null,
                'config' => RawConfig::render($described->config),
            ];
        }

        $t = new Template($this->config, 'ucoreleasetest:rules.twig');
        // For the admin menu include
        $t->addTemplatesFromModule('admin');
        $t->data['filters'] = $filters;
        $t->data['nameErrors'] = array_map(static fn (FilterError $e): string => $e->message, $description->errors);
        $t->data['sps'] = $engine->serviceProviders();
        $t->data['sp'] = $sp;

        $this->menu->addOption('logout', $this->authUtils->getAdminLogoutURL(), Translate::noop('Log out'));
        $template = $this->menu->insert($t);
        $template->getLocalization()->addModuleDomain('ucoreleasetest');

        return $template;
    }
}
