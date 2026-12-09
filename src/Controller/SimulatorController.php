<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Controller;

use InvalidArgumentException;
use SimpleSAML\Configuration;
use SimpleSAML\Error\BadRequest;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\AccessGuard;
use SimpleSAML\Module\ucoreleasetest\CsrfToken;
use SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeCheck;
use SimpleSAML\Module\ucoreleasetest\Engine\AuthorizeOutcome;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine;
use SimpleSAML\Module\ucoreleasetest\Engine\ChainResult;
use SimpleSAML\Module\ucoreleasetest\Engine\DescribedFilter;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterError;
use SimpleSAML\Module\ucoreleasetest\Engine\FilterStatus;
use SimpleSAML\Module\ucoreleasetest\Engine\RemovedAttributes;
use SimpleSAML\Module\ucoreleasetest\Engine\SentAttribute;
use SimpleSAML\Module\ucoreleasetest\Engine\SentDiff;
use SimpleSAML\Module\ucoreleasetest\Engine\TraceEntry;
use SimpleSAML\Module\ucoreleasetest\Engine\UnknownEntityException;
use SimpleSAML\Module\ucoreleasetest\FilterConfigParser;
use SimpleSAML\Module\ucoreleasetest\ModuleConfig;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFileException;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseSerializer;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase;
use SimpleSAML\Module\ucoreleasetest\Saml\AttributeStatement;
use SimpleSAML\Module\ucoreleasetest\Saml\NameId;
use SimpleSAML\Module\ucoreleasetest\SpPicker;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Stringable;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_fill;
use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function get_debug_type;
use function implode;
use function is_array;
use function is_bool;
use function is_scalar;
use function is_string;
use function json_encode;
use function preg_split;
use function sha1;
use function substr;
use function trim;

/**
 * Admin page that runs an SP's chain on made-up attributes and shows what it releases and why.
 * Nothing entered is stored or logged: the result is built from the posted form and only rendered.
 */
final class SimulatorController
{
    private const int EMPTY_ROWS = 3;

    private const string CASE_FILE = 'simulation.yaml';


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
        private ?CsrfToken $csrf = null,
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
        $denied = $this->enter($request);
        if ($denied !== null) {
            return $denied;
        }

        $posted = $request->isMethod('POST');
        $input = $posted ? $request->request->all() : $request->query->all();
        if ($posted && !$this->token()->isValid($input['csrf'] ?? null)) {
            throw new BadRequest('The form token is missing or wrong: reload the simulator and try again.');
        }
        $sp = is_string($input['sp'] ?? null) && $input['sp'] !== '' ? $input['sp'] : null;
        $rows = $this->rows($input['attributes'] ?? []);
        $requesterIds = $this->lines(is_string($input['requesterIds'] ?? null) ? $input['requesterIds'] : '');

        $form = $this->fill($input, $posted, $rows);
        $rows = $form['rows'];
        $fill = $form['fill'];

        $engine = new ChainEngine($this->config, MetaDataStorageHandler::getMetadataHandler(), $this->moduleConfig);
        $result = null;
        if ($posted && $fill === null && $sp !== null) {
            try {
                $result = $this->present(
                    $engine,
                    $engine->run($sp, $entered = $this->attributes($rows), $requesterIds),
                    $sp,
                    $entered,
                );
            } catch (UnknownEntityException $e) {
                throw new NotFound($e->getMessage());
            }
            if (isset($input['download']) && $result['downloadable']) {
                return $this->download($sp, $this->attributes($rows), $result['released'], $requesterIds);
            }
        }

        $t = new Template($this->config, 'ucoreleasetest:simulate.twig');
        // For the admin menu include
        $t->addTemplatesFromModule('admin');
        $t->data['csrf'] = $this->token()->value();
        $t->data['sps'] = SpPicker::options($engine->serviceProviderNames(), SpPicker::term($request), $sp);
        $t->data['spq'] = SpPicker::term($request);
        $t->data['sp'] = $sp;
        $t->data['requesterIds'] = implode("\n", $requesterIds);
        $t->data['rows'] = [...$rows, ...array_fill(0, self::EMPTY_ROWS, ['name' => '', 'values' => ''])];
        $t->data['missingSp'] = $posted && $fill === null && $sp === null;
        $t->data['result'] = $result;
        $this->addFillData($t, $form);

        return $this->withMenu($t);
    }


    /**
     * What the example-user picker and the pasted attributes do to the rows of the input column.
     *
     * @param array<array-key, mixed> $input
     * @param list<array{name: string, values: string}> $rows
     * @return array{
     *     rows: list<array{name: string, values: string}>,
     *     fill: string|null,
     *     paste: string,
     *     fillError: string|null,
     *     fixtures: array<string, list<array{key: string, user: string, attributes: object}>>,
     *     picked: string|null,
     *     fixtureError: string|null
     * }
     */
    private function fill(array $input, bool $posted, array $rows): array
    {
        [$fixtures, $fixtureError] = $this->fixtures();
        $paste = is_string($input['paste'] ?? null) ? $input['paste'] : '';
        $fill = $posted && is_string($input['fill'] ?? null) ? $input['fill'] : null;
        $picked = $posted && is_string($input['fixture'] ?? null) ? $input['fixture'] : '';
        $fillError = null;
        $filled = null;
        if ($fill === 'paste') {
            [$filled, $fillError] = $this->pasted($paste);
        } elseif ($fill === 'fixture') {
            $filled = $fixtures[$picked] ?? null;
            $fillError = $filled === null ? 'fixture' : null;
        }
        if ($fill !== null && $filled !== null) {
            $rows = $this->rowsOf($filled);
        }

        return [
            'rows' => $rows,
            'fill' => $fill,
            'paste' => $paste,
            'fillError' => $fillError,
            'fixtures' => $this->fixturesByFile($fixtures ?? []),
            'picked' => $fill !== 'paste' && isset($fixtures[$picked]) ? $picked : null,
            'fixtureError' => $fixtureError,
        ];
    }


    /**
     * @param array<string, mixed> $form
     */
    private function addFillData(Template $t, array $form): void
    {
        $t->data['paste'] = $form['paste'];
        $t->data['fixtures'] = $form['fixtures'];
        $t->data['pickedFixture'] = $form['picked'];
        $t->data['fixtureError'] = $form['fixtureError'];
        $t->data['fillError'] = $form['fillError'];
    }


    /**
     * @param array<string, array<string, list<mixed>>> $fixtures By "<file>: <user>", as CaseFile::usersIn() keys them
     * @return array<string, list<array{key: string, user: string, attributes: object}>>
     */
    private function fixturesByFile(array $fixtures): array
    {
        $byFile = [];
        foreach ($fixtures as $key => $attributes) {
            [$file, $user] = explode(': ', (string) $key, 2) + [1 => (string) $key];
            $byFile[$file][] = [
                'key' => (string) $key,
                'user' => $user,
                'attributes' => (object) $this->displayAttributes($attributes),
            ];
        }

        return $byFile;
    }


    /**
     * The shared user fixtures of the release cases the module is pointed at.
     *
     * @return array{array<string, array<string, list<mixed>>>|null, string|null} The fixtures, or null with the
     *     reason they cannot be read; null without a reason when no cases path is configured
     */
    private function fixtures(): array
    {
        $path = $this->moduleConfig->getOptionalString('cases.path', null);
        if ($path === null || $path === '') {
            return [null, null];
        }
        try {
            return [CaseFile::usersIn($path), null];
        } catch (CaseFileException $e) {
            return [null, $e->getMessage()];
        }
    }


    /**
     * Attributes pasted as JSON or YAML: attribute name to list of values.
     *
     * @return array{array<string, list<string>>|null, string|null} The attributes, or null with the error
     */
    private function pasted(string $text): array
    {
        $parsed = trim($text) === '' ? [] : FilterConfigParser::parse($text);
        if ($parsed === null) {
            return [null, 'parse'];
        }
        $attributes = [];
        foreach ($parsed as $name => $values) {
            if (!is_string($name) || !is_array($values) || !array_is_list($values)) {
                return [null, 'shape'];
            }
            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    return [null, 'shape'];
                }
            }
            $attributes[$name] = array_map($this->display(...), $values);
        }

        return [$attributes, null];
    }


    /**
     * @param array<string, list<mixed>> $attributes
     * @return list<array{name: string, values: string}>
     */
    private function rowsOf(array $attributes): array
    {
        $rows = [];
        foreach ($attributes as $name => $values) {
            $rows[] = ['name' => (string) $name, 'values' => implode("\n", array_map($this->display(...), $values))];
        }

        return $rows;
    }


    /**
     * Tests one filter alone on made-up attributes: one of the SP's chain or one pasted as JSON or YAML.
     */
    public function filter(Request $request): Response
    {
        $denied = $this->enter($request);
        if ($denied !== null) {
            return $denied;
        }

        $posted = $request->isMethod('POST');
        $input = $posted ? $request->request->all() : $request->query->all();
        if ($posted && !$this->token()->isValid($input['csrf'] ?? null)) {
            throw new BadRequest('The form token is missing or wrong: reload the filter test and try again.');
        }
        $sp = is_string($input['sp'] ?? null) && $input['sp'] !== '' ? $input['sp'] : null;
        $picked = is_string($input['filter'] ?? null) ? $input['filter'] : '';
        $config = is_string($input['config'] ?? null) ? $input['config'] : '';
        $rows = $this->rows($input['attributes'] ?? []);
        $form = $this->fill($input, $posted, $rows);
        $rows = $form['rows'];
        $attributes = $this->attributes($rows);

        $engine = new ChainEngine($this->config, MetaDataStorageHandler::getMetadataHandler(), $this->moduleConfig);
        $chain = [];
        $result = null;
        $error = null;
        try {
            $chain = $sp === null ? [] : $engine->describe($sp)->filters;
            if ($posted && $form['fill'] === null && $sp !== null) {
                [$entry, $filterConfig, $error] = $this->chosenFilter($chain, $picked, $config);
                if ($filterConfig !== null) {
                    $result = $this->present(null, $engine->runFilter($sp, $filterConfig, $attributes, $entry), $sp, $attributes);
                }
            }
        } catch (UnknownEntityException $e) {
            throw new NotFound($e->getMessage());
        }

        $t = new Template($this->config, 'ucoreleasetest:simulate-filter.twig');
        // For the admin menu include
        $t->addTemplatesFromModule('admin');
        $t->data['csrf'] = $this->token()->value();
        $t->data['sps'] = SpPicker::options($engine->serviceProviderNames(), SpPicker::term($request), $sp);
        $t->data['spq'] = SpPicker::term($request);
        $t->data['sp'] = $sp;
        $t->data['chain'] = array_map(
            static fn (DescribedFilter $f): array => [
                'value' => self::filterKey($f->filter),
                'label' => $f->filter->label() . ' - ' . $f->filter->origin,
            ],
            $chain,
        );
        $t->data['picked'] = $picked;
        $t->data['config'] = $config;
        $t->data['rows'] = [...$rows, ...array_fill(0, self::EMPTY_ROWS, ['name' => '', 'values' => ''])];
        $this->addFillData($t, $form);
        $t->data['error'] = $error;
        $t->data['result'] = $result;

        return $this->withMenu($t);
    }


    /**
     * The pasted configuration when there is one, else the picked filter of the chain.
     *
     * @param list<\SimpleSAML\Module\ucoreleasetest\Engine\DescribedFilter> $chain
     * @return array{\SimpleSAML\Module\ucoreleasetest\Engine\FilterEntry|null, array<mixed>|null, string|null} The filter, its configuration and the
     *     reason there is none: 'invalid', 'noclass' or 'none'
     */
    private function chosenFilter(array $chain, string $picked, string $pasted): array
    {
        if (trim($pasted) !== '') {
            $config = FilterConfigParser::parse($pasted);
            if ($config === null) {
                return [null, null, 'invalid'];
            }

            return FilterConfigParser::hasClass($config) ? [null, $config, null] : [null, null, 'noclass'];
        }
        foreach ($chain as $described) {
            if (self::filterKey($described->filter) === $picked) {
                return [$described->filter, $described->config, null];
            }
        }

        return [null, null, 'none'];
    }


    private static function filterKey(FilterEntry $filter): string
    {
        return $filter->id();
    }


    /**
     * The checks every page of the simulator starts with.
     */
    private function enter(Request $request): ?Response
    {
        $denied = $this->guard->check($request);
        if ($denied !== null) {
            return $denied;
        }
        // Before the login, so a disabled page does not reveal it exists
        if (!$this->moduleConfig->getOptionalBoolean('enabled', true)) {
            throw new NotFound();
        }
        $this->authUtils->requireAdmin();

        return null;
    }


    /**
     * Created after the login, which is what gives the session its ID.
     */
    private function token(): CsrfToken
    {
        return $this->csrf ??= CsrfToken::forCurrentSession();
    }


    private function withMenu(Template $t): Template
    {
        $this->menu->addOption('logout', $this->authUtils->getAdminLogoutURL(), Translate::noop('Log out'));
        $template = $this->menu->insert($t);
        $template->getLocalization()->addModuleDomain('ucoreleasetest');

        return $template;
    }


    /**
     * The simulation as a release case file, built from the submitted form and the result just computed.
     *
     * @param array<string, list<string>> $attributes
     * @param list<array{name: string, values: list<array{value: string, producer: string|null}>}> $released
     * @param list<string> $requesterIds
     */
    private function download(string $sp, array $attributes, array $released, array $requesterIds): Response
    {
        $expected = [];
        foreach ($released as $attribute) {
            $expected[$attribute['name']] = array_map(
                static fn (array $value): string => $value['value'],
                $attribute['values'],
            );
        }
        $case = new ReleaseCase(
            self::CASE_FILE,
            'simulated user',
            $sp,
            $attributes,
            $expected,
            requesterIds: $requesterIds,
        );

        return new Response(CaseSerializer::toYaml([$case]), Response::HTTP_OK, [
            'Content-Type' => 'text/yaml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, self::CASE_FILE),
        ]);
    }


    /**
     * The attribute rows as entered, without the empty ones.
     *
     * @return list<array{name: string, values: string}>
     */
    private function rows(mixed $input): array
    {
        $rows = [];
        foreach (is_array($input) ? $input : [] as $row) {
            $name = is_array($row) && is_string($row['name'] ?? null) ? trim($row['name']) : '';
            $values = is_array($row) && is_string($row['values'] ?? null) ? trim($row['values']) : '';
            if ($name !== '' || $values !== '') {
                $rows[] = ['name' => $name, 'values' => $values];
            }
        }

        return $rows;
    }


    /**
     * One value per line; rows without a name or values are left out, and repeated names merged.
     *
     * @param list<array{name: string, values: string}> $rows
     * @return array<string, list<string>>
     */
    private function attributes(array $rows): array
    {
        $attributes = [];
        foreach ($rows as ['name' => $name, 'values' => $values]) {
            $lines = $this->lines($values);
            if ($name !== '' && $lines !== []) {
                $attributes[$name] = [...$attributes[$name] ?? [], ...$lines];
            }
        }

        return $attributes;
    }


    /**
     * @return list<string> The non-empty lines, trimmed
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(
            array_map(trim(...), preg_split('/\R/', $text) ?: []),
            static fn (string $line): bool => $line !== '',
        ));
    }


    /**
     * @param \SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine|null $engine Null for a single filter, which has no SAML view
     * @param array<string, list<string>> $entered
     * @return array{
     *     downloadable: bool,
     *     released: list<array{name: string, values: list<array{value: string, producer: string|null}>}>,
     *     ...
     * }
     */
    private function present(?ChainEngine $engine, ChainResult $result, string $sp, array $entered): array
    {
        $errors = [];
        $failures = [];
        foreach ($result->errors as $error) {
            if ($error->stage === FilterError::LOAD) {
                $errors[] = [
                    'label' => $error->filter->label(),
                    'message' => $error->message,
                    'card' => $this->errorCard($error, $sp),
                ];
            } else {
                $failures[] = $error;
            }
        }

        $released = [];
        foreach ($result->attributes as $name => $values) {
            $released[] = [
                'name' => (string) $name,
                'values' => array_map(
                    fn (mixed $value): array => [
                        'value' => $this->display($value),
                        'producer' => $result->producedBy((string) $name, $value)?->label(),
                    ],
                    array_values((array) $values),
                ),
            ];
        }

        $trace = [];
        $failed = false;
        foreach ($result->trace as $entry) {
            $failure = null;
            foreach ($failures as $error) {
                if ($error->filter === $entry->filter) {
                    $failure = [
                        'message' => $error->message,
                        'received' => $this->displayAttributes($error->attributes ?? []),
                    ];
                }
            }
            $failed = $failed || $entry->status === FilterStatus::Failed;
            $trace[] = [
                'priority' => $entry->filter->priority,
                'label' => $entry->filter->label(),
                'class' => $entry->filter->class,
                'origin' => $entry->filter->origin,
                'originKind' => $this->originKind($entry->filter, $sp),
                'status' => match ($entry->status) {
                    FilterStatus::Ran => 'ran',
                    FilterStatus::PreconditionFalse => 'precondition',
                    FilterStatus::Skipped => 'skipped',
                    FilterStatus::Failed => 'failed',
                    FilterStatus::Denied => 'denied',
                },
                'reason' => $entry->reason,
                'unreproducible' => $entry->unreproducible,
                'limit' => $entry->limit,
                'failure' => $failure,
                'added' => $this->displayAttributes($entry->added),
                'changed' => array_map(
                    fn (array $changes): array => array_map(
                        fn (array $change): array => [
                            'from' => $this->display($change['from']),
                            'to' => $this->display($change['to']),
                        ],
                        $changes,
                    ),
                    $entry->changed,
                ),
                'removed' => $this->displayAttributes($entry->removed),
                'nameIds' => array_map(
                    static fn (string $format, string $value): array => ['format' => $format, 'value' => $value],
                    array_keys($entry->nameIds),
                    array_values($entry->nameIds),
                ),
            ];
        }

        $saml = null;
        $nameId = null;
        $diff = null;
        $completed = $result->chainRan && !$failed && !$result->denied();
        if ($completed) {
            $diff = $this->diff($result->sentDiff($entered));
        }
        if ($engine !== null && $completed) {
            $saml = $this->saml($engine, $result, $sp);
            $nameId = $this->nameId($engine, $result, $sp);
        } elseif ($engine === null && $completed) {
            $nameId = $this->producedNameId($result);
        }
        $failedAt = null;
        $deniedBy = null;
        foreach ($result->trace as $entry) {
            if ($entry->status === FilterStatus::Failed) {
                $failedAt = $this->filterRef($entry->filter);
            } elseif ($entry->status === FilterStatus::Denied) {
                $deniedBy = $this->filterRef($entry->filter);
            }
        }
        foreach ($result->trace as $index => $entry) {
            $trace[$index]['step'] = $this->stepId($entry->filter);
            $trace[$index]['allowed'] = false;
            foreach ($result->authorizations as $check) {
                if ($check->filter === $entry->filter && $check->outcome === AuthorizeOutcome::Allowed) {
                    $trace[$index]['allowed'] = true;
                }
            }
            $trace[$index]['quiet'] = match ($entry->status) {
                FilterStatus::PreconditionFalse, FilterStatus::Skipped => true,
                FilterStatus::Ran => !$trace[$index]['allowed'] && $entry->unreproducible === null
                    && $entry->nameIds === []
                    && !($entry->added !== [] || $entry->changed !== [] || $entry->removed !== []),
                default => false,
            };
        }

        return [
            'chainRan' => $result->chainRan,
            'single' => $engine === null,
            'downloadable' => $completed && $engine !== null,
            'failed' => $failed,
            'denied' => $result->denied(),
            'authorizations' => array_map(
                fn (AuthorizeCheck $check): array => [
                    'label' => $check->filter->label(),
                    'step' => $this->stepId($check->filter),
                    'origin' => $check->filter->origin,
                    'originKind' => $this->originKind($check->filter, $sp),
                    'deny' => $check->deny,
                    'regex' => $check->regex,
                    'rules' => $check->rules,
                    'spEntityIds' => $check->spEntityIds,
                    'outcome' => match ($check->outcome) {
                        AuthorizeOutcome::Allowed => 'allowed',
                        AuthorizeOutcome::Denied => 'denied',
                        AuthorizeOutcome::PreconditionFalse => 'precondition',
                        AuthorizeOutcome::NotRun => 'notRun',
                    },
                    'failedAttributes' => $check->failedAttributes,
                ],
                $result->authorizations,
            ),
            'skipped' => count(array_filter(
                $result->trace,
                static fn (TraceEntry $entry): bool => $entry->status === FilterStatus::Skipped,
            )),
            'failedAt' => $failedAt === null ? null : [
                ...$failedAt,
                'message' => $failures === [] ? '' : $failures[0]->message,
            ],
            'deniedBy' => $deniedBy,
            'diff' => $diff,
            'saml' => $saml,
            'nameId' => $nameId,
            'loadErrors' => $errors,
            'released' => $released,
            'trace' => $trace,
        ];
    }


    /**
     * @return array{
     *     rows: list<array{name: string, status: string, values: list<string>, previous: list<string>,
     *         by: array{label: string, step: string}|null, example: string|null}>,
     *     removed: list<array{by: array{label: string, step: string}, rows: array<string, list<string>>}>,
     *     added: int,
     *     changed: int,
     *     removedCount: int
     * }
     */
    private function diff(SentDiff $diff): array
    {
        return [
            'rows' => array_map(
                fn (SentAttribute $attribute): array => [
                    'name' => $attribute->name,
                    'status' => $attribute->status,
                    'values' => array_map($this->display(...), $attribute->values),
                    'previous' => array_map($this->display(...), $attribute->previous),
                    'by' => $attribute->by === null ? null : $this->filterRef($attribute->by),
                    'example' => $attribute->example,
                ],
                $diff->attributes,
            ),
            'removed' => array_map(
                fn (RemovedAttributes $group): array => [
                    'by' => $this->filterRef($group->filter),
                    'rows' => $this->displayAttributes($group->attributes),
                ],
                $diff->removed,
            ),
            'added' => $diff->count(SentAttribute::ADDED),
            'changed' => $diff->count(SentAttribute::CHANGED),
            'removedCount' => $diff->removedCount(),
        ];
    }


    /**
     * @return array{label: string, step: string}
     */
    private function filterRef(FilterEntry $filter): array
    {
        return ['label' => $filter->label(), 'step' => $this->stepId($filter)];
    }


    private function stepId(FilterEntry $filter): string
    {
        return 'urt-step-' . substr(sha1($filter->id()), 0, 10);
    }


    /**
     * A filter that failed to load, as the data of its compact card, which links to its card in the rules view.
     *
     * @return array<string, mixed>
     */
    private function errorCard(FilterError $error, string $sp): array
    {
        $filter = $error->filter;

        return [
            'id' => $filter->id(),
            'anchor' => $filter->anchor(),
            'priority' => $filter->priority,
            'class' => $filter->class,
            'origin' => $filter->origin,
            'originKind' => $this->originKind($filter, $sp),
            'loadError' => $error->message,
            'skipReason' => null,
            'warning' => true,
            'hidden' => false,
            'tokens' => [],
            'limit' => null,
        ];
    }


    /**
     * @return array<string, mixed>
     */
    private function saml(ChainEngine $engine, ChainResult $result, string $sp): array
    {
        [$idpMetadata, $spMetadata] = $engine->metadataFor($sp);
        try {
            $statement = AttributeStatement::build(
                $idpMetadata,
                $spMetadata,
                $this->displayAttributes($result->attributes),
            );
        } catch (InvalidArgumentException $e) {
            throw new BadRequest($e->getMessage());
        }

        $attributes = [];
        foreach ($statement->attributes as $name => $values) {
            $attributes[] = ['name' => (string) $name, 'encoding' => $statement->encodings[$name], 'values' => $values];
        }

        return ['nameFormat' => $statement->nameFormat, 'included' => $statement->included, 'attributes' => $attributes];
    }


    /**
     * @return array{format: string, value: string, requested: string, origin: string,
     *     by: array{label: string, step: string}|null, example: bool}|null
     */
    private function nameId(ChainEngine $engine, ChainResult $result, string $sp): ?array
    {
        [$idpMetadata, $spMetadata] = $engine->metadataFor($sp);
        $nameId = NameId::decide($idpMetadata, $spMetadata, $result);

        return $nameId === null ? null : [
            'format' => $nameId->format,
            'value' => $nameId->value,
            'requested' => $nameId->requested,
            'origin' => $nameId->origin,
            'by' => $nameId->producer === null ? null : $this->filterRef($nameId->producer),
            'example' => !$nameId->reproducible,
        ];
    }


    /**
     * The NameID a single filter leaves in the state: no metadata decides anything, so there is no origin.
     *
     * @return array{format: string, value: string, requested: string, origin: null,
     *     by: array{label: string, step: string}|null, example: bool}|null
     */
    private function producedNameId(ChainResult $result): ?array
    {
        foreach ($result->nameIds as $format => $value) {
            $by = $result->nameIdProducer($format);

            return [
                'format' => $format,
                'value' => $value,
                'requested' => $format,
                'origin' => null,
                'by' => $by === null ? null : $this->filterRef($by),
                'example' => !NameId::reproducible($result, $format),
            ];
        }

        return null;
    }


    private function originKind(FilterEntry $filter, string $sp): string
    {
        return match ($filter->origin) {
            '' => 'pasted',
            'authproc.idp' => 'config',
            $sp => 'sp',
            default => 'idp',
        };
    }


    /**
     * @param array<string, mixed> $attributes
     * @return array<string, list<string>>
     */
    private function displayAttributes(array $attributes): array
    {
        return array_map(
            fn (mixed $values): array => array_map($this->display(...), array_values((array) $values)),
            $attributes,
        );
    }


    /**
     * Filters may produce non-string values, such as a NameID object for eduPersonTargetedID.
     */
    private function display(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            $value instanceof Stringable => (string) $value,
            is_array($value) => (string) json_encode($value),
            default => get_debug_type($value),
        };
    }
}
