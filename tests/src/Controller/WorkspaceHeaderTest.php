<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Controller;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\Controller\RulesController;
use SimpleSAML\Module\ucoreleasetest\Controller\SimulatorController;
use SimpleSAML\Module\ucoreleasetest\CsrfToken;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;

use function preg_quote;
use function urlencode;

/**
 * The header shared by the three pages: SP picker and tabs.
 */
final class WorkspaceHeaderTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const array PAGES = [
        'rules' => ['rules', 'ucoreleasetest/rules'],
        'simulator' => ['simulate', 'ucoreleasetest/simulate'],
        'filter test' => ['filter', 'ucoreleasetest/simulate/filter'],
    ];


    private string $defaultLocale;


    protected function setUp(): void
    {
        $this->defaultLocale = Locale::getDefault();
        Locale::setDefault('en');
        $_SERVER['REQUEST_URI'] = '/';
        putenv('SIMPLESAMLPHP_CONFIG_DIR=' . self::INSTALLATION . '/config');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
        $config = Configuration::getInstance()->toArray();
        $config['language.default'] = 'en';
        Configuration::setPreLoadedConfig(Configuration::loadFromArray($config, '[ARRAY]', 'simplesaml'), 'config.php');
    }


    protected function tearDown(): void
    {
        Locale::setDefault($this->defaultLocale);
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return self::PAGES;
    }


    #[DataProvider('pages')]
    public function testTheThreeTabsKeepTheSpAndMarkTheActiveOne(string $page, string $path): void
    {
        $html = $this->render($page, ['sp' => self::SP_TWO]);

        $sp = urlencode(self::SP_TWO);
        foreach (['ucoreleasetest/rules', 'ucoreleasetest/simulate', 'ucoreleasetest/simulate/filter'] as $tab) {
            $this->assertMatchesRegularExpression(
                '#<a class="urt-tab"[^>]* href="[^"]*' . preg_quote($tab . '?sp=' . $sp, '#') . '"#',
                $html,
            );
        }
        $this->assertSame(1, preg_match_all('# aria-current="page"#', $html, $found));
        $this->assertMatchesRegularExpression(
            '#<a class="urt-tab"[^>]* href="[^"]*' . preg_quote($path . '?sp=' . $sp, '#') . '" aria-current="page"#',
            $html,
        );
    }


    #[DataProvider('pages')]
    public function testTheTabsHaveNoSpWhenNoneIsPicked(string $page, string $path): void
    {
        $html = $this->render($page, []);

        $this->assertMatchesRegularExpression('#<a class="urt-tab"[^>]* href="[^"?]*ucoreleasetest/simulate"#', $html);
    }


    #[DataProvider('pages')]
    public function testThePickerShowsTheNameAndTheEntityIdOfTheSelectedSp(string $page, string $path): void
    {
        $html = $this->render($page, ['sp' => self::SP_ONE]);

        $this->assertMatchesRegularExpression(
            '#<summary class="urt-sp-current">.*Library portal.*' . preg_quote(self::SP_ONE, '#') . '.*</summary>#s',
            $html,
        );
    }


    #[DataProvider('pages')]
    public function testThePickerOptionsAreLinksThatKeepTheCurrentPage(string $page, string $path): void
    {
        $html = $this->render($page, ['sp' => self::SP_ONE]);

        $this->assertMatchesRegularExpression(
            '#<a class="urt-sp-opt" href="[^"]*' . preg_quote($path . '?sp=' . urlencode(self::SP_TWO), '#') . '"[^>]*>'
            . '<span class="urt-sp-name">[^<]*</span><span class="urt-sp-entity">'
            . preg_quote(self::SP_TWO, '#') . '</span></a>#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<a class="urt-sp-opt" href="[^"]*' . preg_quote($path . '?sp=' . urlencode(self::SP_ONE), '#')
            . '" aria-current="true">#',
            $html,
        );
    }


    #[DataProvider('pages')]
    public function testThePickerSearchFiltersByNameOrEntityIdWithoutJavaScript(string $page, string $path): void
    {
        $html = $this->render($page, ['spq' => 'BIBLIOTECA']);

        $this->assertMatchesRegularExpression('#<form[^>]* method="get"[^>]*>[^<]*<input[^>]* name="spq"#', $html);
        $this->assertStringContainsString(urlencode(self::SP_ONE), $html);
        $this->assertStringNotContainsString('?sp=' . urlencode(self::SP_TWO), $html);
        $this->assertStringContainsString('<details class="urt-sp" open>', $html);
        $this->assertStringContainsString('<details class="urt-sp">', $this->render($page, []));
    }


    #[DataProvider('pages')]
    public function testLoadsTheAssetsWithoutInlineScriptOrStyle(string $page, string $path): void
    {
        $html = $this->render($page, []);

        $this->assertMatchesRegularExpression('#<link[^>]* href="[^"]*ucoreleasetest/assets/css/ucoreleasetest\.css#', $html);
        $this->assertMatchesRegularExpression('#<script[^>]* src="[^"]*ucoreleasetest/assets/js/ucoreleasetest\.js#', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)|<style|\son[a-z]+\s*=|\sstyle\s*=/i', $html);
    }


    /**
     * @param array<string, string> $query
     */
    private function render(string $page, array $query): string
    {
        $auth = $this->createStub(Utils\Auth::class);
        $request = Request::create('/', 'GET', $query);
        if ($page === 'rules') {
            $response = (new RulesController(Configuration::getInstance(), $auth, new Menu(), []))->index($request);
        } else {
            $controller = new SimulatorController(
                Configuration::getInstance(),
                $auth,
                new Menu(),
                [],
                new CsrfToken('fixture-secret', 'fixture-session'),
            );
            $response = $page === 'simulate' ? $controller->index($request) : $controller->filter($request);
        }
        $this->assertInstanceOf(Template::class, $response);

        return $response->getContents();
    }
}
