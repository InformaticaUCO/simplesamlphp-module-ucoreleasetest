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
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;
use SimpleSAML\Module\ucoreleasetest\RulesView\ConfigTokens;
use SimpleSAML\Module\ucoreleasetest\RulesView\RawConfig;
use SimpleSAML\Module\ucoreleasetest\SpPicker;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_key_exists;
use function in_array;
use function is_string;
use function sha1;
use function stripos;
use function substr;
use function trim;

/**
 * Admin page listing the authproc chain, for the config and IdP filters or for a chosen SP.
 */
final class RulesController
{
    private const array ORIGINS = ['config', 'idp', 'sp'];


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
        private readonly ?bool $supportsFilterName = null,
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

        $engine = new ChainEngine(
            $this->config,
            MetaDataStorageHandler::getMetadataHandler(),
            $this->moduleConfig,
            $this->supportsFilterName,
        );
        try {
            $description = $engine->describe($sp);
        } catch (UnknownEntityException $e) {
            throw new NotFound($e->getMessage());
        }

        $term = $this->term($request, 'q');
        $origin = $this->term($request, 'origin');
        $origin = in_array($origin, self::ORIGINS, true) ? $origin : '';
        $warn = $this->term($request, 'flag') === 'warn';

        $filters = [];
        $counts = ['' => 0, 'config' => 0, 'idp' => 0, 'sp' => 0, 'warn' => 0];
        $shown = 0;
        foreach ($description->filters as $described) {
            $entry = $described->filter;
            // Masked once, so a card cannot show a secret
            $config = RawConfig::mask($described->config);
            $originKind = match ($entry->origin) {
                'authproc.idp' => 'config',
                $description->idpEntityId => 'idp',
                default => 'sp',
            };
            $unsupportedName = $entry->name === null && array_key_exists('%name', $config);
            $warning = $described->loadError !== null || $unsupportedName;
            $id = $entry->id();
            $text = $entry->label() . "\n" . $entry->class . "\n" . RawConfig::render($config);
            // Hidden, not left out, so the chip counts stay whole and a script can show them again
            $hidden = ($origin !== '' && $origin !== $originKind)
                || ($warn && !$warning)
                || ($term !== '' && stripos($text, $term) === false);
            $filters[] = [
                'id' => $id,
                'anchor' => 'urt-f' . substr(sha1($id), 0, 10),
                'priority' => $entry->priority,
                'name' => $entry->name,
                'class' => $entry->class,
                'origin' => $entry->origin,
                'originKind' => $originKind,
                'unsupportedName' => $unsupportedName,
                'warning' => $warning,
                'hidden' => $hidden,
                'loadError' => $described->loadError,
                'skipReason' => $described->skipReason,
                'tokens' => ConfigTokens::rows($config, $entry->name !== null),
            ];
            ++$counts[''];
            ++$counts[$originKind];
            $counts['warn'] += $warning ? 1 : 0;
            $shown += $hidden ? 0 : 1;
        }

        $t = new Template($this->config, 'ucoreleasetest:rules.twig');
        // For the admin menu include
        $t->addTemplatesFromModule('admin');
        $t->data['filters'] = $filters;
        $t->data['sps'] = SpPicker::options($engine->serviceProviderNames(), SpPicker::term($request), $sp);
        $t->data['sp'] = $sp;
        $t->data['shown'] = $shown;
        $t->data['counts'] = $counts;
        $t->data['origin'] = $origin;
        $t->data['warn'] = $warn;
        $t->data['q'] = $term;
        $t->data['spq'] = SpPicker::term($request);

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
}
