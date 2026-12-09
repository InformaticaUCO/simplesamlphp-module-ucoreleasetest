<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Controller;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Error\Exception as SspException;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Locale\Translate;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\Controller\RulesController;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function count;
use function preg_match_all;
use function preg_quote;
use function urlencode;

require_once __DIR__ . '/../../../hooks/hook_adminmenu.php';

final class RulesControllerTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const string SP_SECRET = 'https://sp-secret.example.org/sp';


    private string $defaultLocale;


    protected function setUp(): void
    {
        // The available languages are checked against the ICU data of the process locale
        $this->defaultLocale = Locale::getDefault();
        Locale::setDefault('en');
        $_SERVER['REQUEST_URI'] = '/';
        $this->useLanguage('en');
    }


    protected function tearDown(): void
    {
        Locale::setDefault($this->defaultLocale);
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    public function testWithoutAnSpListsOneCardPerConfigAndIdpFilterInRunOrder(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression(
            '#<span class="urt-prio"[^>]*>50</span>.*<span class="urt-prio"[^>]*>60</span>.*'
            . '<span class="urt-prio"[^>]*>65</span>.*<span class="urt-prio"[^>]*>80</span>.*'
            . '<span class="urt-prio"[^>]*>80</span>.*<span class="urt-prio"[^>]*>90</span>#s',
            $html,
        );
        $this->assertSame(6, $this->visible($html));
        $this->assertStringContainsString(
            '<h3 class="urt-card-title urt-card-title--class">core:AttributeAdd</h3>',
            $html,
        );
        $this->assertStringContainsString(DisplayNameFromParts::class, $html);
        $this->assertStringNotContainsString('staffOnly', $html);
    }


    public function testACardHasTheOriginLaneAndAMetaLine(): void
    {
        $html = $this->page(['sp' => self::SP_TWO]);

        $this->assertStringContainsString('urt-o-config', $html);
        $this->assertStringContainsString('urt-o-idp', $html);
        $this->assertStringContainsString('urt-o-sp', $html);
        $this->assertMatchesRegularExpression('#<p class="urt-meta"><span class="urt-origin"[^>]*>SP</span>#', $html);
        $this->assertMatchesRegularExpression(
            '#<p class="urt-meta"><span class="urt-origin"[^>]*>config.php</span>#',
            $html,
        );
    }


    public function testConfigurationIsShownAsTypedTokens(): void
    {
        $html = $this->page();

        $this->assertStringContainsString(
            '<dt><b class="urt-attr">eduPersonAffiliation</b></dt>'
            . '<dd><span class="urt-vals"><code class="urt-val">member</code></span></dd>',
            $html,
        );
        $this->assertStringContainsString('<dt>identifyingAttribute</dt>', $html);
        $this->assertStringNotContainsString('<dt>class</dt>', $html);
    }


    public function testNestedArraysAreFoldedAndPositionalEntriesShareARow(): void
    {
        $html = $this->page(['sp' => self::SP_ONE]);

        $this->assertStringContainsString(
            '<dt>0–2</dt><dd><span class="urt-vals"><b class="urt-attr">uid</b> '
            . '<b class="urt-attr">mail</b> <code class="urt-val">urn:oasis:names:tc:SAML:attribute:subject-id</code>',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#eduPersonEntitlement</b></dt>.*<details class="urt-fold"><summary>#s',
            $this->page(['sp' => 'https://sp-authorize-deny.example.org/sp']),
        );
    }


    public function testThePreconditionIsAKey(): void
    {
        $html = $this->page(['sp' => self::SP_TWO]);

        $this->assertSame(1, substr_count($html, '<dt>%precondition</dt>'));
        $this->assertStringContainsString(
            '<pre class="urt-php"><code><span class="urt-php-kw">return</span> '
            . '<span class="urt-php-name">in_array</span>(<span class="urt-php-str">&quot;staff&quot;</span>',
            $html,
        );
    }


    public function testCorePhpCodeIsFormattedOneStatementPerLine(): void
    {
        $html = $this->page(['sp' => 'https://sp-random-php.example.org/sp']);

        $this->assertMatchesRegularExpression(
            '#<pre class="urt-php"><code><span class="urt-php-var">\$attributes</span>[^\n]*;\n'
            . '<span class="urt-php-kw">unset</span>#',
            $html,
        );
    }


    public function testEveryCardHasATestLinkAndAStableId(): void
    {
        $html = $this->page(['sp' => self::SP_TWO]);

        $this->assertSame(8, substr_count($html, 'class="urt-link"'));
        $this->assertMatchesRegularExpression(
            '#<a class="urt-link" href="[^"]*simulate/filter\?sp=[^"]*&amp;filter=95%40[^"]*">Test</a>#',
            $html,
        );
        preg_match_all('#<li class="urt-card [^"]*" id="(urt-f[0-9a-f]+)"#', $html, $ids);
        $this->assertCount(8, $ids[1]);
        $this->assertSame($ids[1], array_values(array_unique($ids[1])));
    }


    public function testAFilterThatFailsToLoadHasTheBadgeAndItsError(): void
    {
        $html = $this->page(['sp' => 'https://sp-broken-load.example.org/sp']);

        $this->assertSame(2, substr_count($html, '<span class="urt-badge urt-badge--err">Does not load</span>'));
        $this->assertStringContainsString('No module named &#039;nomodule&#039; has been installed.', $html);
        $this->assertStringContainsString('urt-card--err', $html);
    }


    public function testAFilterWithANameKeyHasNoBadgeAndIsLabelledByClassAndPriority(): void
    {
        $html = $this->page(['sp' => 'https://sp-five.example.org/sp']);

        $this->assertStringNotContainsString('urt-badge', $html);
        $this->assertStringContainsString('<dt>%name</dt>', $html);
        $this->assertStringContainsString(
            '<h3 class="urt-card-title urt-card-title--class">core:AttributeAdd</h3>',
            $html,
        );
    }


    public function testSkippedFiltersHaveTheGreyBadgeWithTheReason(): void
    {
        $html = $this->page(['sp' => 'https://sp-four.example.org/sp']);

        $this->assertSame(2, substr_count($html, 'urt-badge--off'));
        $this->assertMatchesRegularExpression(
            '#<span class="urt-badge urt-badge--off" title="Interactive: it redirects the user[^"]*">'
            . 'Skipped when simulating</span>#',
            $html,
        );
        $this->assertStringContainsString('It writes logs or statistics', $html);
    }


    public function testNothingElseGetsABadge(): void
    {
        $html = $this->page();

        $this->assertStringNotContainsString('urt-badge', $html);
        $this->assertStringNotContainsString('Unnamed filter', $html);
        $this->assertStringNotContainsString('Duplicate name', $html);
        $this->assertStringNotContainsString('Name errors', $html);
    }


    public function testChipsCountByOriginAndWarnings(): void
    {
        $html = $this->page(['sp' => 'https://sp-broken-load.example.org/sp']);

        $this->assertMatchesRegularExpression('#data-urt-origin=""[^>]*aria-pressed="true"[^>]*>All <span class="urt-count">9</span>#', $html);
        $this->assertMatchesRegularExpression('#data-urt-origin="config"[^>]*>config.php <span class="urt-count">3</span>#', $html);
        $this->assertMatchesRegularExpression('#data-urt-origin="idp"[^>]*>IdP <span class="urt-count">3</span>#', $html);
        $this->assertMatchesRegularExpression('#data-urt-origin="sp"[^>]*>SP <span class="urt-count">3</span>#', $html);
        $this->assertMatchesRegularExpression('#data-urt-flag="warn"[^>]*>With warnings <span class="urt-count">2</span>#', $html);
    }


    public function testOriginChipFiltersWithoutJavaScript(): void
    {
        $html = $this->page(['sp' => self::SP_TWO, 'origin' => 'sp']);

        $this->assertMatchesRegularExpression('#data-urt-origin="sp"[^>]*aria-pressed="true"#', $html);
        $this->assertSame(2, $this->visible($html));
        $this->assertStringContainsString('staffOnly', $html);
        $this->assertMatchesRegularExpression(
            '#<button type="submit" class="urt-chip[^"]*" name="origin" value="idp"#',
            $html,
        );
    }


    public function testWarningChipFiltersWithoutJavaScript(): void
    {
        $html = $this->page(['sp' => 'https://sp-broken-load.example.org/sp', 'flag' => 'warn']);

        $this->assertSame(2, $this->visible($html));
        $this->assertMatchesRegularExpression('#data-urt-flag="warn"[^>]*aria-pressed="true"#', $html);
    }


    public function testSearchMatchesClassAttributeNameAndValue(): void
    {
        $byClass = $this->page(['q' => 'subjectid']);
        $this->assertSame(1, $this->visible($byClass));

        $byName = $this->page(['q' => 'schacHomeOrganization']);
        $this->assertSame(2, $this->visible($byName));

        $byValue = $this->page(['q' => 'example.org']);
        $this->assertSame(1, $this->visible($byValue));
    }


    public function testSearchWithoutAMatchShowsTheEmptyState(): void
    {
        $html = $this->page(['q' => 'zzzz']);

        $this->assertStringContainsString('No filter matches the search.', $html);
        $this->assertSame(0, $this->visible($html));
    }


    public function testSearchNeverMatchesMaskedSecrets(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET, 'q' => 'fixture-bind-password']);

        $this->assertSame(0, $this->visible($html));
        $this->assertStringContainsString('No filter matches the search.', $html);
    }


    public function testSearchKeepsItsTermAndTheSpInTheForm(): void
    {
        $html = $this->page(['sp' => self::SP_TWO, 'q' => 'a"b']);

        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('value="a&quot;b"', $html);
        $this->assertStringContainsString('<input type="hidden" name="sp" value="' . self::SP_TWO . '">', $html);
    }


    public function testSecretsAreMaskedAndValuesEscaped(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertStringContainsString('<code class="urt-val">ldap.example.org</code>', $html);
        $this->assertStringContainsString('<code class="urt-val">********</code>', $html);
        $this->assertSame(2, substr_count($html, '********'));
        $this->assertStringNotContainsString('fixture-bind-password', $html);
        $this->assertStringNotContainsString('fixture-api-token', $html);
        $this->assertStringContainsString('&lt;b&gt;not markup&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>not markup', $html);
        $this->assertStringContainsString('&lt;i&gt;y&lt;/i&gt;', $html);
    }


    public function testMaskAddMasksMoreKeysInCardsAndSearch(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET], ['mask.add' => ['NOTE']]);

        $this->assertSame(3, substr_count($html, '********'));
        $this->assertStringNotContainsString('not markup', $html);
        $searched = $this->page(['sp' => self::SP_SECRET, 'q' => 'not markup'], ['mask.add' => ['note']]);
        $this->assertSame(0, $this->visible($searched));
    }


    public function testThePageIsRenderedInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->page(['sp' => 'https://sp-four.example.org/sp']);

        $this->assertStringContainsString('<title>Reglas de authproc</title>', $html);
        $this->assertStringContainsString('Todos', $html);
        $this->assertStringContainsString('Con avisos', $html);
        $this->assertStringContainsString('Se omite al simular', $html);
        $this->assertStringContainsString('Probar</a>', $html);
    }


    public function testPickerWorksWithoutJavaScript(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('#<form[^>]* method="get"[^>]*>[^<]*<input[^>]* name="spq"#', $html);
        $this->assertStringContainsString('<button type="submit"', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)|\son[a-z]+\s*=/i', $html);
    }


    public function testSpSearchMatchesTheEntityId(): void
    {
        $html = $this->page(['spq' => 'sp-two']);

        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '"#', $html);
        $this->assertDoesNotMatchRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode('https://sp-one.example.org/sp'), '#') . '"#', $html);
    }


    public function testSpSearchMatchesTheDisplayName(): void
    {
        $html = $this->page(['spq' => 'BIBLIOTECA']);

        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode('https://sp-one.example.org/sp'), '#') . '"#', $html);
        $this->assertStringContainsString('Library portal', $html);
        $this->assertDoesNotMatchRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '"#', $html);
    }


    public function testSpSearchMatchesTheUiInfoDisplayName(): void
    {
        $html = $this->page(['spq' => 'intranet']);

        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '"#', $html);
        $this->assertDoesNotMatchRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode('https://sp-one.example.org/sp'), '#') . '"#', $html);
    }


    public function testSpSearchKeepsThePickedSpListed(): void
    {
        $html = $this->page(['sp' => self::SP_TWO, 'spq' => 'biblioteca']);

        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '" aria-current="true"#', $html);
        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode('https://sp-one.example.org/sp'), '#') . '"#', $html);
    }


    public function testAnUnknownSpIsNotFound(): void
    {
        $this->expectException(NotFound::class);

        $this->page(['sp' => 'https://typo.example.org/sp']);
    }


    public function testAccessIsDeniedWithoutTheAdminLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->once())->method('requireAdmin')->willThrowException(new SspException('Not admin'));

        $this->expectException(SspException::class);
        $this->expectExceptionMessage('Not admin');

        $this->controller([], $auth)->index(new Request());
    }


    public function testTheModuleConfigCanTurnThePageOff(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->never())->method('requireAdmin');

        $this->expectException(NotFound::class);

        $this->controller(['rules.enabled' => false], $auth)->index(new Request());
    }


    public function testAClientOutsideTheAllowedRangesGets403BeforeTheLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->never())->method('requireAdmin');
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']);

        $response = $this->controller(['allowed.ips' => ['10.0.0.0/8']], $auth)->index($request);

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }


    public function testTheModuleMasterSwitchTurnsThePageOff(): void
    {
        $this->expectException(NotFound::class);

        $this->controller(['enabled' => false])->index(new Request());
    }


    public function testThePageIsInTheAdminMenu(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression(
            '#<li class="pure-menu-item pure-menu-selected">\s*'
            . '<a href="[^"]*ucoreleasetest/rules"[^>]*>Authproc rules</a>#',
            $html,
        );
    }


    public function testTheAdminMenuEntryIsTranslated(): void
    {
        $this->useLanguage('es');
        $template = new Template(Configuration::getInstance(), 'admin:status.twig');

        ucoreleasetest_hook_adminmenu($template);

        $this->assertArrayHasKey('ucoreleasetest', $template->data['menu']);
        $this->assertSame(
            'Reglas de authproc',
            Translate::translateSingularGettext($template->data['menu']['ucoreleasetest']['name']),
        );
    }


    public function testAnAttributeLimitWithoutAListShowsTheSpListItApplies(): void
    {
        $html = $this->page(['sp' => 'https://sp-metadata-limit.example.org/sp']);

        $this->assertMatchesRegularExpression(
            '#<p class="urt-note urt-limit">Allows only the attributes listed in the SP metadata:\s*'
            . '<b class="urt-attr">uid</b>, <b class="urt-attr">eduPersonAffiliation: student</b></p>#',
            $html,
        );
    }


    public function testTheAdminMenuEntryGoesBeforeLogOut(): void
    {
        $template = new Template(Configuration::getInstance(), 'admin:status.twig');
        $template->data['menu'] = [
            'main' => ['url' => '/admin/', 'name' => 'Configuration'],
            'logout' => ['url' => '/logout', 'name' => 'Log out'],
        ];

        ucoreleasetest_hook_adminmenu($template);

        $this->assertSame(['main', 'ucoreleasetest', 'logout'], array_keys($template->data['menu']));
    }


    /**
     * @return array<string, array{array<string, bool>}>
     */
    public static function switchesOff(): array
    {
        return [
            'rules view off' => [['rules.enabled' => false]],
            'module off' => [['enabled' => false]],
        ];
    }


    /**
     * @param array<string, bool> $moduleConfig
     */
    #[DataProvider('switchesOff')]
    public function testTheAdminMenuHasNoEntryWhenThePageIsOff(array $moduleConfig): void
    {
        Configuration::setPreLoadedConfig(Configuration::loadFromArray($moduleConfig), 'module_ucoreleasetest.php');
        $template = new Template(Configuration::getInstance(), 'admin:status.twig');

        ucoreleasetest_hook_adminmenu($template);

        $this->assertArrayNotHasKey('ucoreleasetest', $template->data['menu'] ?? []);
    }


    public function testEveryEnglishMessageHasASpanishTranslation(): void
    {
        $english = $this->catalogue('en');
        $spanish = $this->catalogue('es');

        $this->assertNotSame([], $english);
        $this->assertSame(array_keys($english), array_keys($spanish));
        $this->assertNotContains('', $spanish);
    }


    public function testEveryTemplateMessageIsInTheCatalogue(): void
    {
        $used = [];
        foreach (glob(__DIR__ . '/../../../templates/{,includes/}*.twig', GLOB_BRACE) ?: [] as $template) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)+)'\|trans/", (string) file_get_contents($template), $matches);
            $used = [...$used, ...array_map(stripslashes(...), $matches[1])];
        }

        $this->assertNotSame([], $used);
        $this->assertSame([], array_values(array_diff($used, array_keys($this->catalogue('es')))));
        $this->assertSame([], array_values(array_diff($used, array_keys($this->catalogue('en')))));
    }


    private function visible(string $html): int
    {
        preg_match_all('#<li class="urt-card [^"]*" id="[^"]*"(?! hidden)#', $html, $matches);

        return count($matches[0]);
    }


    private function useLanguage(string $language): void
    {
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
        $config = Configuration::getInstance()->toArray();
        $config['language.default'] = $language;
        Configuration::setPreLoadedConfig(
            Configuration::loadFromArray($config, '[ARRAY]', 'simplesaml'),
            'config.php',
        );
    }


    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $moduleConfig
     */
    private function page(array $query = [], array $moduleConfig = []): string
    {
        $response = $this->controller($moduleConfig)->index(new Request($query));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertInstanceOf(Template::class, $response);

        return $response->getContents();
    }


    /**
     * @param array<string, mixed> $moduleConfig
     */
    private function controller(
        array $moduleConfig = [],
        ?Utils\Auth $auth = null,
    ): RulesController {
        return new RulesController(
            Configuration::getInstance(),
            $auth ?? $this->createStub(Utils\Auth::class),
            new Menu(),
            $moduleConfig,
        );
    }


    /**
     * @return array<string, string>
     */
    private function catalogue(string $language): array
    {
        $po = (string) file_get_contents(
            __DIR__ . '/../../../locales/' . $language . '/LC_MESSAGES/ucoreleasetest.po',
        );
        preg_match_all('/^msgid "(.+)"\nmsgstr "(.*)"$/m', $po, $matches);

        return array_combine(array_map(stripcslashes(...), $matches[1]), $matches[2]);
    }
}
