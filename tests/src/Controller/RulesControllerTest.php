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

use function preg_quote;
use function urlencode;

require_once __DIR__ . '/../../../hooks/hook_adminmenu.php';

final class RulesControllerTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string IDP = 'https://idp.example.org/saml2/idp/metadata.php';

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


    public function testWithoutAnSpListsTheConfigAndIdpFiltersInRunOrder(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression(
            '#core:AttributeAdd \(50\).*core:AttributeAdd \(60\).*saml:SubjectID \(65\).*'
            . 'core:AttributeAdd \(80\).*core:AttributeAdd \(80\).*DisplayNameFromParts \(90\)#s',
            $html,
        );
        $this->assertStringContainsString('<code>' . DisplayNameFromParts::class . '</code>', $html);
        $this->assertStringContainsString('config.php', $html);
        $this->assertStringContainsString(self::IDP, $html);
        $this->assertStringNotContainsString('staffOnly', $html);
    }


    public function testShowsEachFiltersRawConfiguration(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('identifyingAttribute: &quot;uid&quot;', $html);
        $this->assertStringContainsString("eduPersonAffiliation:\n  - &quot;member&quot;", $html);
    }


    public function testWithAnSpAddsItsFiltersAndKeepsItPicked(): void
    {
        $html = $this->page(['sp' => self::SP_TWO]);

        $this->assertStringContainsString('core:AttributeAdd (95)', $html);
        $this->assertStringContainsString('staffOnly', $html);
        $this->assertStringContainsString('%precondition', $html);
        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '" aria-current="true"#', $html);
        $this->assertMatchesRegularExpression('#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode('https://sp-one.example.org/sp'), '#') . '"#', $html);
    }


    public function testCoreFiltersAreDescribedInPlainLanguage(): void
    {
        $html = $this->page();

        $this->assertStringContainsString(
            'Add &quot;member&quot; to eduPersonAffiliation, keeping its existing values.',
            $html,
        );
        $this->assertStringContainsString('Raw configuration', $html);
    }


    public function testRawConfigurationStaysAvailableForRenderedFilters(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression(
            '#Add &quot;member&quot; to eduPersonAffiliation.*?<details>.*?'
            . 'eduPersonAffiliation:\n  - &quot;member&quot;#s',
            $html,
        );
    }


    public function testOtherFiltersShowOnlyTheirRawConfiguration(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertSame(1, preg_match('#ldap:AttributeAddFromLDAP.*?</tr>#s', $html, $row));
        $this->assertStringContainsString('ldap.hostname: &quot;ldap.example.org&quot;', $row[0]);
        $this->assertStringNotContainsString('<details>', $row[0]);
    }


    public function testPlainLanguageIsTranslated(): void
    {
        $this->useLanguage('es');

        $html = $this->page();

        $this->assertStringContainsString(
            'Añade &quot;member&quot; a eduPersonAffiliation, conservando sus valores actuales.',
            $html,
        );
        $this->assertStringContainsString('Configuración sin procesar', $html);
    }


    public function testValuesInPlainLanguageAreEscaped(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertStringContainsString(
            'Add &quot;&lt;b&gt;not markup&lt;/b&gt;&quot; to note, keeping its existing values.',
            $html,
        );
    }


    public function testPhpFilterShowsItsCodeEscaped(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertMatchesRegularExpression(
            '#Run this PHP code on the attributes:\s*<pre>\$attributes\[&\#039;x&\#039;\] = '
            . '\[&\#039;&lt;i&gt;y&lt;/i&gt;&\#039;\];#',
            $html,
        );
    }


    public function testPickerWorksWithoutJavaScript(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('#<form[^>]* method="get"[^>]*>[^<]*<input[^>]* name="spq"#', $html);
        $this->assertStringContainsString('<button type="submit"', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)|\son[a-z]+\s*=/i', $html);
    }


    public function testUnnamedFiltersAreFlaggedAndShownAsClassPlusPriority(): void
    {
        $html = $this->page();

        $this->assertSame(6, substr_count($html, 'Unnamed filter'));
        $this->assertStringContainsString('core:AttributeAdd (50)', $html);
    }


    public function testAFilterThatFailsToLoadShowsItsErrorInPlaceAndThePageRenders(): void
    {
        $html = $this->page(['sp' => 'https://sp-broken-load.example.org/sp']);

        $this->assertStringContainsString('Failed to load', $html);
        $this->assertStringContainsString('No module named &#039;nomodule&#039; has been installed.', $html);
        $this->assertSame(2, substr_count($html, 'Failed to load'));
        $this->assertMatchesRegularExpression(
            '#core:AttributeConditionalAdd \(71\).*Failed to load.*core:AttributeAdd \(72\).*'
            . 'nomodule:NoSuchFilter \(73\).*Failed to load#s',
            $html,
        );
    }


    public function testNameErrorsAreListed(): void
    {
        $html = $this->page(['sp' => 'https://sp-five.example.org/sp']);

        $this->assertStringContainsString('Name errors', $html);
        $this->assertStringContainsString('does not support it', $html);
    }


    public function testNoNameErrorsSectionWhenThereAreNone(): void
    {
        $this->assertStringNotContainsString('Name errors', $this->page());
    }


    public function testSkippedFiltersAreMarkedNotSimulatedWithTheReason(): void
    {
        $html = $this->page(['sp' => 'https://sp-four.example.org/sp']);

        $this->assertSame(2, substr_count($html, 'Not simulated'));
        $this->assertStringContainsString('Interactive: it redirects the user', $html);
        $this->assertStringContainsString('It writes logs or statistics', $html);
    }


    public function testPreconditionIsShownOnTheFiltersThatHaveOne(): void
    {
        $html = $this->page(['sp' => self::SP_TWO]);

        $this->assertSame(1, substr_count($html, 'Precondition:'));
        $this->assertStringContainsString('in_array(&quot;staff&quot;', $html);
    }


    public function testSearchMatchesTheFilterClass(): void
    {
        $html = $this->page(['q' => 'subjectid']);

        $this->assertStringContainsString('saml:SubjectID (65)', $html);
        $this->assertStringNotContainsString('core:AttributeAdd (60)', $html);
    }


    public function testSearchMatchesAnAttributeName(): void
    {
        $html = $this->page(['q' => 'schacHomeOrganization']);

        $this->assertStringContainsString('core:AttributeAdd (60)', $html);
        $this->assertStringContainsString('saml:SubjectID (65)', $html);
        $this->assertStringNotContainsString('core:AttributeAdd (50)', $html);
    }


    public function testSearchMatchesAnAttributeValue(): void
    {
        $html = $this->page(['q' => 'example.org']);

        $this->assertStringContainsString('core:AttributeAdd (60)', $html);
        $this->assertStringNotContainsString('core:AttributeAdd (50)', $html);
    }


    public function testSearchWithinAnSpChain(): void
    {
        $html = $this->page(['sp' => self::SP_TWO, 'q' => 'staffonly']);

        $this->assertStringContainsString('core:AttributeAdd (95)', $html);
        $this->assertStringNotContainsString('core:AttributeAdd (50)', $html);
    }


    public function testSearchNeverMatchesMaskedSecrets(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET, 'q' => 'fixture-bind-password']);

        $this->assertStringNotContainsString('ldap:AttributeAddFromLDAP', $html);
        $this->assertStringContainsString('No filter matches the search.', $html);
    }


    public function testSearchKeepsItsTermInTheForm(): void
    {
        $html = $this->page(['q' => 'a"b']);

        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('value="a&quot;b"', $html);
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


    public function testSecretsAreMasked(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertStringContainsString('ldap.hostname: &quot;ldap.example.org&quot;', $html);
        $this->assertStringContainsString('ldap.password: ********', $html);
        $this->assertStringNotContainsString('fixture-bind-password', $html);
    }


    public function testSecretsAreMaskedInPlainLanguageToo(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertStringContainsString('apiToken: ********', $html);
        $this->assertStringContainsString('to apiToken, keeping its existing values.', $html);
        $this->assertStringNotContainsString('fixture-api-token', $html);
    }


    public function testConfigurationIsEscaped(): void
    {
        $html = $this->page(['sp' => self::SP_SECRET]);

        $this->assertStringContainsString('&lt;b&gt;not markup&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>not markup', $html);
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


    public function testThePageIsRenderedInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->page();

        $this->assertStringContainsString('<title>Reglas de authproc</title>', $html);
        $this->assertStringContainsString('Configuración (config.php)', $html);
        $this->assertStringContainsString('Prioridad', $html);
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
    private function controller(array $moduleConfig = [], ?Utils\Auth $auth = null): RulesController
    {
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
