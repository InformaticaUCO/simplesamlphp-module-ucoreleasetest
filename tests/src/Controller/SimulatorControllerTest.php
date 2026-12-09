<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Controller;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\Configuration;
use SimpleSAML\Error\BadRequest;
use SimpleSAML\Error\Exception as SspException;
use SimpleSAML\Error\NotFound;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\admin\Controller\Menu;
use SimpleSAML\Module\ucoreleasetest\Controller\RulesController;
use SimpleSAML\Module\ucoreleasetest\Controller\SimulatorController;
use SimpleSAML\Module\ucoreleasetest\CsrfToken;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseFile;
use SimpleSAML\Module\ucoreleasetest\ReleaseCase\CaseRunner;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RandomLoginToken;
use SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter;
use SimpleSAML\Utils;
use SimpleSAML\XHTML\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function preg_quote;
use function urlencode;

final class SimulatorControllerTest extends TestCase
{
    private const string INSTALLATION = __DIR__ . '/../../fixtures/installation';

    private const string USERS = __DIR__ . '/../../fixtures/users';

    private const string SP_ONE = 'https://sp-one.example.org/sp';

    private const string SP_TWO = 'https://sp-two.example.org/sp';

    private const string SP_THREE = 'https://sp-three.example.org/sp';

    private const string SP_AUTHORIZE = 'https://sp-authorize.example.org/sp';

    private const string SP_IDENTIFIERS = 'https://sp-identifiers.example.org/sp';

    private const string PERSISTENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';

    private const string TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';

    private const array STUDENT = [
        ['uid', 'student01'],
        ['mail', 'student01@example.org'],
        ['givenName', 'Ana'],
        ['sn', 'Example'],
    ];


    private string $defaultLocale;

    /** @var list<string> */
    private array $tempFiles = [];


    protected function setUp(): void
    {
        $this->defaultLocale = Locale::getDefault();
        Locale::setDefault('en');
        $_SERVER['REQUEST_URI'] = '/';
        $this->useLanguage('en');
    }


    protected function tearDown(): void
    {
        array_map(unlink(...), $this->tempFiles);
        $this->tempFiles = [];
        Locale::setDefault($this->defaultLocale);
        putenv('SIMPLESAMLPHP_CONFIG_DIR');
        Configuration::clearInternalState();
        MetaDataStorageHandler::clearInternalState();
    }


    public function testTheFormPostsTheCsrfToken(): void
    {
        $html = $this->html($this->get());

        $this->assertMatchesRegularExpression('#<form class="urt-panel"[^>]*method="post"[^>]*>#', $html);
        $this->assertStringContainsString('name="csrf" value="' . $this->token()->value() . '"', $html);
    }


    public function testReleasedAttributesAreShownWithTheFilterThatProducedEachValue(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#data-attribute="mail".*?core:AttributeAlter \(55\).*?<code class="urt-val">student01@alumni\.example\.org</code>#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#urt-diff--(?:same|add|chg)" data-attribute="givenName"#', $html);
    }


    public function testTheTraceStepOfAnAttributeLimitWithoutAListShowsTheListItApplied(): void
    {
        $html = $this->html($this->simulate('https://sp-metadata-limit.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<span class="urt-prio">80</span>.*?<p class="urt-note urt-limit">'
            . 'Allows only the attributes listed in the SP metadata:\s*<b class="urt-attr">uid</b>#s',
            $html,
        );
    }


    public function testSentAttributesAreADiffWithTheProducingFilterLinkedToItsTraceStep(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--chg" data-attribute="mail">(?:(?!</li>).)*'
            . '<a class="urt-by" href="\#urt-step-[^"]+" data-urt-step="[^"]+">core:AttributeAlter \(55\)</a>'
            . '(?:(?!</li>).)*<code class="urt-val urt-val--old">student01@example\.org</code>'
            . ' <code class="urt-val">student01@alumni\.example\.org</code></span></li>#s',
            $html,
        );
        $this->assertSame(1, preg_match('#data-attribute="mail".*?href="\#(urt-step-[^"]+)"#s', $html, $step));
        $this->assertStringContainsString('id="' . $step[1] . '"', $html);
        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--same" data-attribute="uid">(?:(?!</li>).)*student01#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#data-attribute="uid"(?:(?!</li>).)*urt-by#s', $html);
        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--add" data-attribute="tag">(?:(?!</li>).)*class="urt-by"[^>]*>'
            . 'core:AttributeAdd \(86\)#s',
            $html,
        );
    }


    public function testRemovedAttributesAreGroupedUnderTheFilterThatRemovedThem(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff-group urt-diff--del"><a class="urt-by"[^>]*>core:AttributeLimit \(99\)</a>'
            . '.*?<li class="urt-diff urt-diff--del" data-attribute="givenName">'
            . '(?:(?!</li>).)*<code class="urt-val">Ana</code>#s',
            $html,
        );
        $this->assertSame(1, substr_count($html, 'urt-diff-group urt-diff--del'));
    }


    public function testTheVerdictCountsTheSentAttributesAndTheTallyChipsFilterTheList(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<div class="urt-verdict urt-verdict--ok" role="status">(?:(?!</div>).)*Access allowed'
            . '(?:(?!</div>).)*4 attributes#s',
            $html,
        );
        $this->assertMatchesRegularExpression('#urt-tchip--add"[^>]*data-urt-diff-filter="add"[^>]*>\+2</button>#', $html);
        $this->assertMatchesRegularExpression('#urt-tchip--chg"[^>]*>~1</button>#', $html);
        $this->assertMatchesRegularExpression('#urt-tchip--del"[^>]*>−6</button>#u', $html);
    }


    public function testTheVerdictCountsTheSkippedFiltersAndOffersTheDownload(): void
    {
        $html = $this->html($this->simulate('https://sp-four.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression('#data-urt-show-skipped="1"[^>]*>2 skipped</button>#', $html);
        $this->assertMatchesRegularExpression(
            '#<button type="submit" form="urt-sim-form" name="download" value="1"[^>]*>Download case</button>#',
            $html,
        );
    }


    public function testTheResultHasTheSentSamlAndTraceTabs(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#role="tablist".*?role="tab"[^>]*>Sent.*?role="tab"[^>]*>SAML assertion.*?role="tab"[^>]*>Trace#s',
            $html,
        );
        $this->assertStringNotContainsString('id="before-sp"', $html);
        $this->assertStringNotContainsString('Before the SP filters', $html);
    }


    public function testADeniedVerdictNamesTheFilterAndTheBlamedAttributes(): void
    {
        $html = $this->html($this->simulate(self::SP_AUTHORIZE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<div class="urt-verdict urt-verdict--err" role="status">(?:(?!</div>).)*Access denied'
            . '(?:(?!</div>).)*<a href="\#urt-step-[^"]+" data-urt-step="[^"]+">authorize:Authorize \(70\)</a>#s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<p class="urt-pre"><b class="urt-attr">eduPersonAffiliation</b>'
            . ' <code class="urt-val">/\^staff\$/</code> <code class="urt-val">/\^faculty\$/</code></p>#',
            $html,
        );
        $this->assertStringNotContainsString('Access check', $html);
        $this->assertStringNotContainsString('urt-r-panel-released', $html);
    }


    public function testAFailingChainVerdictNamesTheFilterAndTheError(): void
    {
        $html = $this->html($this->simulate('https://sp-throws.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<div class="urt-verdict urt-verdict--err" role="status">(?:(?!</div>).)*The chain fails'
            . '(?:(?!</div>).)*data-urt-step="[^"]+">[^<]*\(72\)</a>.*?The filter failed#s',
            $html,
        );
        $this->assertStringNotContainsString('urt-r-panel-released', $html);
    }


    public function testAChainThatCannotBeBuiltShowsOneCompactCardPerLoadErrorLinkedToItsRuleCard(): void
    {
        $html = $this->html($this->simulate('https://sp-broken-load.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#urt-verdict--err" role="status">(?:(?!</div>).)*The chain cannot be built#s',
            $html,
        );
        $this->assertSame(2, substr_count($html, '<article class="urt-card urt-o-sp urt-card--err'));
        $this->assertMatchesRegularExpression(
            '#<article class="urt-card urt-o-sp urt-card--err"[^>]*>(?:(?!</article>).)*<span class="urt-prio"[^>]*>73</span>'
            . '(?:(?!</article>).)*<a class="urt-card-link" href="[^"]*ucoreleasetest/rules\?sp='
            . urlencode('https://sp-broken-load.example.org/sp') . '[^"]*\#urt-f[0-9a-f]{10}">'
            . 'nomodule:NoSuchFilter</a>(?:(?!</article>).)*No module named &\#039;nomodule&\#039; has been installed\.#s',
            $html,
        );
        $this->assertStringNotContainsString('urt-card-cfg"><dl', $html);
        $this->assertStringNotContainsString('urt-card-actions', $html);
    }


    public function testTheResultIsInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertStringContainsString('Acceso permitido', $html);
        $this->assertMatchesRegularExpression('#role="tab"[^>]*>Enviados#', $html);
        $this->assertMatchesRegularExpression('#role="tab"[^>]*>Aserción SAML#', $html);
        $this->assertStringContainsString('Descargar caso', $html);
    }


    public function testEachRowCanHaveSeveralValuesOnePerLine(): void
    {
        $html = $this->html($this->simulate(self::SP_TWO, [
            ['uid', 'staff01'],
            ['eduPersonAffiliation', "staff\r\nmember\n"],
        ]));

        $this->assertMatchesRegularExpression('#data-attribute="staffOnly".*?<code class="urt-val">yes</code>#s', $html);
        $this->assertMatchesRegularExpression(
            '#data-attribute="eduPersonAffiliation".*?<code class="urt-val">staff</code>'
            . ' <code class="urt-val">member</code>#s',
            $html,
        );
    }


    public function testTheTraceIsATimelineOfStepsInPriorityOrderWithOriginAndWhatEachFilterDid(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<ol class="urt-trace[^"]*">.*?'
            . '<li class="urt-step urt-o-config"[^>]*data-urt-step-id[^>]*><span class="urt-prio">50</span>'
            . '.*?core:AttributeAdd.*?urt-diff--add.*?eduPersonAffiliation.*?member.*?</li>#s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<li class="urt-step urt-o-sp"[^>]*><span class="urt-prio">55</span>.*?urt-diff--chg.*?mail.*?'
            . 'urt-val--old">student01@example\.org.*?student01@alumni\.example\.org.*?</li>#s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<li class="urt-step urt-o-sp"[^>]*><span class="urt-prio">99</span>.*?urt-diff--del.*?givenName.*?Ana.*?</li>#s',
            $html,
        );
        $this->assertMatchesRegularExpression('#<li class="urt-step urt-o-idp"[^>]*><span class="urt-prio">60</span>#', $html);
        $this->assertMatchesRegularExpression('#<span class="urt-prio">50</span>.*?<span class="urt-prio">55</span>#s', $html);
        $this->assertStringNotContainsString('urt-divider', $html);
    }


    public function testTheTraceCanShowOnlyTheStepsThatChangedSomething(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression('#data-urt-trace-mode="changes" aria-pressed="true">Only changes</button>#', $html);
        $this->assertMatchesRegularExpression('#data-urt-trace-mode="all" aria-pressed="false">All <span class="urt-count">\+[1-9]#', $html);
        $this->assertDoesNotMatchRegularExpression(
            '#<li class="urt-step[^"]*"[^>]*data-urt-quiet="1"[^>]*><span class="urt-prio">50</span>#',
            $html,
        );
    }


    public function testTheSamlViewShowsNamesNameFormatAndValuesAsTheIdpEncodesThem(): void
    {
        $html = $this->html($this->simulate(self::SP_TWO, [
            ['uid', 'staff01'],
            ['sn', 'Example'],
            ['mail', 'staff01@example.org'],
        ]));

        $this->assertMatchesRegularExpression(
            '#id="urt-r-panel-saml".*?urn:oasis:names:tc:SAML:2\.0:attrname-format:basic#s',
            $html,
        );
        // SP encoding base64 for uid, IdP encoding base64 for sn, plain mail
        $this->assertMatchesRegularExpression(
            '#data-saml-attribute="uid">(?:(?!class="urt-xn").)*base64(?:(?!class="urt-xn").)*'
            . '<code class="urt-val">c3RhZmYwMQ==</code>#s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#data-saml-attribute="sn">(?:(?!class="urt-xn").)*<code class="urt-val">RXhhbXBsZQ==</code>#s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#data-saml-attribute="mail">(?:(?!class="urt-xn").)*<code class="urt-val">staff01@example\.org</code>#s',
            $html,
        );
    }


    public function testTheSamlViewUsesTheUriNameFormatByDefault(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#id="urt-r-panel-saml".*?urn:oasis:names:tc:SAML:2\.0:attrname-format:uri#s',
            $html,
        );
    }


    public function testNeitherViewIsShownWhenTheChainFails(): void
    {
        $html = $this->html($this->simulate('https://sp-throws.example.org/sp', self::STUDENT));

        $this->assertStringNotContainsString('urt-r-panel-saml', $html);
        $this->assertStringNotContainsString('urt-r-panel-released', $html);
    }


    public function testTheTraceMarksFiltersWhosePreconditionWasFalseAsQuiet(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^"]*"[^>]*data-urt-quiet="1"[^>]*><span class="urt-prio">87</span>'
            . '(?:(?!<li class="urt-step).)*Precondition false#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '#<span class="urt-prio">86</span>(?:(?!<li class="urt-step).)*Precondition false#s',
            $html,
        );
    }


    public function testTheTraceMarksSkippedFiltersAsQuietWithTheReasonOnHover(): void
    {
        $html = $this->html($this->simulate('https://sp-four.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^"]*"[^>]*data-urt-quiet="1" data-urt-skipped="1"[^>]*><span class="urt-prio">85</span>'
            . '(?:(?!<li class="urt-step).)*urt-badge--off" title="Interactive: it redirects the user[^"]*">Skipped when simulating#s',
            $html,
        );
    }


    public function testAFilterThatRanWithoutChangingAnythingIsQuiet(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#data-urt-quiet="1"[^>]*><span class="urt-prio">\d+</span>(?:(?!<li class="urt-step).)*No changes#s',
            $html,
        );
    }


    public function testAFailingFilterIsMarkedWithItsErrorAndTheAttributesItReceived(): void
    {
        $html = $this->html($this->simulate('https://sp-throws.example.org/sp', self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step urt-o-[a-z]+ urt-step--err"[^>]*><span class="urt-prio">72</span>(?:(?!<li class="urt-step).)*Failed'
            . '(?:(?!<li class="urt-step).)*The filter failed(?:(?!<li class="urt-step).)*Attributes received(?:(?!<li class="urt-step).)*before(?:(?!<li class="urt-step).)*</li>#s',
            $html,
        );
        $this->assertStringNotContainsString('<span class="urt-prio">73</span>', $html);
        $this->assertStringContainsString('The chain fails', $html);
    }


    public function testLoadErrorsAreShownInsteadOfAResult(): void
    {
        $html = $this->html($this->simulate('https://sp-broken-load.example.org/sp', self::STUDENT));

        $this->assertStringContainsString('The chain cannot be built', $html);
        $this->assertStringContainsString('No module named &#039;nomodule&#039; has been installed.', $html);
        $this->assertStringContainsString('nomodule:NoSuchFilter', $html);
        $this->assertStringNotContainsString('urt-diffs', $html);
        $this->assertStringNotContainsString('role="tab"', $html);
    }


    public function testTheInputIsKeptAfterSubmit(): void
    {
        $html = $this->html($this->simulate(
            self::SP_TWO,
            [['uid', 'staff01'], ['eduPersonAffiliation', "staff\nmember"], ['a"b', 'x<y']],
        ));

        $this->assertStringContainsString('<input type="hidden" name="sp" value="' . self::SP_TWO . '">', $html);
        $this->assertStringContainsString('value="eduPersonAffiliation"', $html);
        $this->assertMatchesRegularExpression('#<textarea[^>]*>staff\nmember</textarea>#', $html);
        $this->assertStringContainsString('value="a&quot;b"', $html);
        $this->assertStringContainsString('>x&lt;y</textarea>', $html);
    }


    public function testThereAreAlwaysEmptyRowsToAddAttributes(): void
    {
        $html = $this->html($this->get());

        $this->assertStringContainsString('name="attributes[0][name]"', $html);
        $this->assertStringContainsString('name="attributes[2][values]"', $html);
        $this->assertStringContainsString('value=""', $html);
    }


    public function testAPostWithoutAValidTokenIsRejectedAndNothingRuns(): void
    {
        $request = Request::create('/', 'POST', ['csrf' => 'forged', 'sp' => self::SP_ONE, 'attributes' => []]);

        $this->expectException(BadRequest::class);

        $this->controller()->index($request);
    }


    public function testWithoutAnSpTheFormAsksForOne(): void
    {
        $html = $this->html($this->simulate('', self::STUDENT));

        $this->assertStringContainsString('Pick a service provider.', $html);
        $this->assertStringNotContainsString('Released attributes', $html);
    }


    public function testAnUnknownSpIsNotFound(): void
    {
        $this->expectException(NotFound::class);

        $this->simulate('https://typo.example.org/sp', self::STUDENT);
    }


    public function testTheSpInTheQueryIsPicked(): void
    {
        $html = $this->html($this->get(['sp' => self::SP_TWO]));

        $this->assertMatchesRegularExpression(
            '#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_TWO), '#') . '" aria-current="true"#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<a class="urt-sp-opt" href="[^"]*sp=' . preg_quote(urlencode(self::SP_ONE), '#') . '"[^>]*>'
            . '<span class="urt-sp-name">Library portal#',
            $html,
        );
        $this->assertStringNotContainsString('Released attributes', $html);
    }


    public function testTheRulesViewLinksToTheSimulatorForTheSpBeingViewed(): void
    {
        $rules = new RulesController(Configuration::getInstance(), $this->createStub(Utils\Auth::class), new Menu(), []);

        $html = $this->html($rules->index(new Request(['sp' => self::SP_TWO])));

        $this->assertStringContainsString('ucoreleasetest/simulate?sp=' . urlencode(self::SP_TWO) . '"', $html);
    }


    public function testAccessIsDeniedWithoutTheAdminLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->once())->method('requireAdmin')->willThrowException(new SspException('Not admin'));

        $this->expectException(SspException::class);
        $this->expectExceptionMessage('Not admin');

        $this->get([], [], $auth);
    }


    public function testTheModuleMasterSwitchTurnsThePageOffBeforeTheLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->never())->method('requireAdmin');

        $this->expectException(NotFound::class);

        $this->get([], ['enabled' => false], $auth);
    }


    public function testAClientOutsideTheAllowedRangesGets403BeforeTheLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->never())->method('requireAdmin');
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']);

        $response = $this->controller(['allowed.ips' => ['10.0.0.0/8']], $auth)->index($request);

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }


    public function testADeniedUserSeesTheVerdictAndTheTraceUpToTheDenyingFilter(): void
    {
        $html = $this->html($this->simulate(self::SP_AUTHORIZE, self::STUDENT));

        $this->assertStringContainsString('Access denied', $html);
        $this->assertMatchesRegularExpression(
            '#urt-step--err"[^>]*><span class="urt-prio">70</span>(?:(?!<li class="urt-step).)*urt-badge--err">Denied#s',
            $html,
        );
        $this->assertStringNotContainsString('<span class="urt-prio">75</span>', $html);
    }


    public function testAnAllowedUserSeesTheAllowedVerdictAndTheSentAttributes(): void
    {
        $html = $this->html($this->simulate(self::SP_AUTHORIZE, [...self::STUDENT, ['eduPersonAffiliation', 'staff']]));

        $this->assertStringContainsString('Access allowed', $html);
        $this->assertStringNotContainsString('Access denied', $html);
        $this->assertMatchesRegularExpression('#data-attribute="afterAuthorize".*?<code class="urt-val">yes</code>#s', $html);
    }


    public function testInDenyModeTheBlamedAttributeShowsTheRulesOfTheFilter(): void
    {
        $html = $this->html($this->simulate(
            'https://sp-authorize-deny.example.org/sp',
            [['uid', 'alum01'], ['eduPersonAffiliation', 'alum']],
        ));

        $this->assertMatchesRegularExpression(
            '#<p class="urt-pre"><b class="urt-attr">eduPersonAffiliation</b> <code class="urt-val">alum</code></p>#',
            $html,
        );
    }


    public function testADeniedSimulationHasNoDownloadOrSamlStatement(): void
    {
        $html = $this->html($this->simulate(self::SP_AUTHORIZE, self::STUDENT));

        $this->assertStringNotContainsString('name="download"', $html);
        $this->assertStringNotContainsString('urt-r-panel-saml', $html);
        $this->assertInstanceOf(
            Template::class,
            $this->simulate(self::SP_AUTHORIZE, self::STUDENT, ['download' => '1']),
        );
    }


    public function testTheResultShowsTheNameIdAFilterProducesAboveTheAttributes(): void
    {
        $html = $this->html($this->simulate(self::SP_IDENTIFIERS, [['uid', 'student01']]));

        $this->assertMatchesRegularExpression(
            '#id="urt-r-panel-released"[^>]*>\s*<dl class="urt-nameid" data-urt-nameid="'
            . preg_quote(self::PERSISTENT, '#') . '">\s*<dt>NameID</dt><dd><code class="urt-val">[0-9a-f]{40}</code>'
            . ' <a class="urt-by" href="\#urt-step-[0-9a-f]{10}"[^>]*>saml:PersistentNameID \(72\)</a></dd>'
            . '\s*<dt>Format</dt><dd>' . $this->format(self::PERSISTENT, 'persistent')
            . ' <span class="urt-nameid-origin">SP</span></dd>\s*</dl>\s*<ul class="urt-diffs">#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#<dl class="urt-nameid"(?:(?!</dl>).)*urt-example#s', $html);
    }


    public function testANameIdNoFilterProducesIsARandomTransientSentWithAWarning(): void
    {
        $html = $this->html($this->simulate(self::SP_TWO, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<dl class="urt-nameid" data-urt-nameid="' . preg_quote(self::TRANSIENT, '#') . '">'
            . '\s*<dt>NameID</dt><dd><code class="urt-val">_[0-9a-f]{42}</code></dd>'
            . '\s*<dt>Format</dt><dd>' . $this->format(self::TRANSIENT, 'transient')
            . ' <span class="urt-nameid-warn">SP requests ' . $this->format(self::PERSISTENT, 'persistent')
            . '</span></dd>#s',
            $html,
        );
    }


    public function testATransientNameIdTheSpAsksForNeedsNoFilterAndSaysNoMore(): void
    {
        $html = $this->html($this->simulate(self::SP_ONE, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<dt>NameID</dt><dd><code class="urt-val">_[0-9a-f]{42}</code></dd>'
            . '\s*<dt>Format</dt><dd>' . $this->format(self::TRANSIENT, 'transient')
            . ' <span class="urt-nameid-origin">SP</span></dd>#',
            $html,
        );
        $this->assertStringNotContainsString('urt-nameid-warn', $html);
    }


    public function testATransientNameIdAFilterProducesIsNamedWithNoMarker(): void
    {
        $html = $this->html($this->simulateRandom());

        $this->assertMatchesRegularExpression(
            '#<dl class="urt-nameid" data-urt-nameid="' . preg_quote(self::TRANSIENT, '#') . '">'
            . '\s*<dt>NameID</dt><dd><code class="urt-val">[^<]+</code>'
            . ' <a class="urt-by"[^>]*>saml:TransientNameID \(72\)</a></dd>'
            . '\s*<dt>Format</dt><dd>' . $this->format(self::TRANSIENT, 'transient')
            . ' <span class="urt-nameid-origin">default</span></dd>#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#<dl class="urt-nameid"(?:(?!</dl>).)*urt-example#s', $html);
    }


    public function testAStepThatSetsTheNameIdShowsItAndIsNotQuiet(): void
    {
        $html = $this->html($this->simulate(self::SP_IDENTIFIERS, [['uid', 'student01']]));

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^"]*" id="urt-step-[0-9a-f]{10}" data-urt-step-id="[^"]*">'
            . '<span class="urt-prio">72</span>.*?saml:PersistentNameID.*?'
            . '<li class="urt-diff urt-diff--add" data-urt-step-nameid="' . preg_quote(self::PERSISTENT, '#') . '">'
            . '.*?NameID.*?<code class="urt-val">[0-9a-f]{40}</code>#s',
            $html,
        );
    }


    public function testTheSamlViewShowsTheNameIdWhereTheAssertionHasIt(): void
    {
        $html = $this->html($this->simulate(self::SP_IDENTIFIERS, [['uid', 'student01']]));

        $this->assertMatchesRegularExpression(
            '#id="urt-r-panel-saml".*?<span class="urt-xt">&lt;Subject</span>.*?'
            . '<div class="urt-xl" data-saml-nameid="' . preg_quote(self::PERSISTENT, '#') . '">'
            . '<span class="urt-xt">&lt;NameID</span> <span class="urt-xa">Format=<span class="urt-xs" title="'
            . preg_quote(self::PERSISTENT, '#') . '">"…nameid-format:persistent"</span>'
            . '.*?<code class="urt-val">[0-9a-f]{40}</code><span class="urt-xt">&lt;/NameID&gt;</span>'
            . ' <span class="urt-xnote"><a class="urt-by"[^>]*>saml:PersistentNameID \(72\)</a>#s',
            $html,
        );
    }


    public function testTheSamlViewShowsTheNameFormatOnEachAttribute(): void
    {
        $html = $this->html($this->simulate(self::SP_IDENTIFIERS, [['uid', 'student01']]));

        $this->assertMatchesRegularExpression(
            '#<div class="urt-xn" data-saml-attribute="uid">\s*'
            . '<div class="urt-xl"><span class="urt-xt">&lt;Attribute</span>'
            . ' <span class="urt-xa urt-xa--key">Name=<span class="urt-xs">"uid"</span></span>'
            . ' <span class="urt-xa urt-xa--dim">NameFormat=<span class="urt-xs" title="'
            . preg_quote('urn:oasis:names:tc:SAML:2.0:attrname-format:uri', '#') . '">"…attrname-format:uri"</span>#',
            $html,
        );
    }


    public function testTheSamlViewWarnsOfANameIdNoFilterProduces(): void
    {
        $html = $this->html($this->simulate(self::SP_TWO, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#data-saml-nameid="[^"]*">.*?&lt;/NameID&gt;</span> <span class="urt-xnote">'
            . '<span class="urt-nameid-warn">SP requests <code[^>]*>persistent</code></span>#',
            $html,
        );
    }


    public function testTheNameIdLabelsAreTranslated(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->simulateRandom());

        $this->assertMatchesRegularExpression(
            '#<dt>Formato</dt><dd><code[^>]*>transient</code> <span class="urt-nameid-origin">por defecto</span>#',
            $html,
        );
    }


    public function testTestAFilterShowsTheNameIdTheFilterProduces(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "saml:AttributeNameID", "identifyingAttribute": "uid", "Format": "'
                . self::PERSISTENT . '"}',
        ]));

        $this->assertMatchesRegularExpression(
            '#<dl class="urt-nameid" data-urt-nameid="' . preg_quote(self::PERSISTENT, '#') . '">'
            . '\s*<dt>NameID</dt><dd><code class="urt-val">student01</code>'
            . ' <a class="urt-by"[^>]*>saml:AttributeNameID \(0\)</a></dd>'
            . '\s*<dt>Format</dt><dd>' . $this->format(self::PERSISTENT, 'persistent') . '</dd>#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#<dl class="urt-nameid"(?:(?!</dl>).)*urt-example#s', $html);
    }


    public function testANameIdFromANonReproducibleStepIsMarkedAsNotReproducible(): void
    {
        $controller = $this->controller(['nonreproducible.add' => ['saml:PersistentNameID']]);
        $html = $this->html($controller->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => self::SP_IDENTIFIERS,
            'attributes' => [['name' => 'uid', 'values' => 'student01']],
        ])));

        $this->assertMatchesRegularExpression(
            '#<dl class="urt-nameid" data-urt-nameid="' . preg_quote(self::PERSISTENT, '#') . '">'
            . '\s*<dt>NameID</dt><dd><code class="urt-val">[0-9a-f]{40}</code>'
            . '(?:(?!</dd>).)*<span class="urt-example">Not reproducible</span></dd>#s',
            $html,
        );
    }


    public function testTestAFilterMarksANameIdFromANonReproducibleFilterAsNotReproducible(): void
    {
        $controller = $this->controller(['nonreproducible.add' => ['saml:AttributeNameID']]);
        $html = $this->html($controller->filter(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => self::SP_ONE,
            'attributes' => [['name' => 'uid', 'values' => 'student01']],
            'config' => '{"class": "saml:AttributeNameID", "identifyingAttribute": "uid", "Format": "'
                . self::PERSISTENT . '"}',
        ])));

        $this->assertMatchesRegularExpression(
            '#<dl class="urt-nameid" data-urt-nameid="' . preg_quote(self::PERSISTENT, '#') . '">'
            . '\s*<dt>NameID</dt><dd><code class="urt-val">student01</code>'
            . '(?:(?!</dd>).)*<span class="urt-example">Not reproducible</span></dd>#s',
            $html,
        );
    }


    public function testADeniedLoginShowsNoNameId(): void
    {
        $html = $this->html($this->simulate(self::SP_AUTHORIZE, self::STUDENT));

        $this->assertStringNotContainsString('urt-nameid', $html);
    }


    public function testTheNameIdIsShownInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->simulate(self::SP_TWO, self::STUDENT));

        $this->assertMatchesRegularExpression(
            '#<span class="urt-nameid-warn">El SP pide <code title="' . preg_quote(self::PERSISTENT, '#')
            . '">persistent</code></span>#',
            $html,
        );
    }


    public function testAPastedAuthorizeFilterShowsItsRulesAndTheDenial(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "authorize:Authorize", "eduPersonAffiliation": ["/^staff$/"]}',
        ]));

        $this->assertMatchesRegularExpression(
            '#urt-verdict--err.*?Access denied.*?eduPersonAffiliation.*?<code class="urt-val">/\^staff\$/</code>#s',
            $html,
        );
    }


    public function testAnSpWithoutAuthorizeHasNoAccessCheck(): void
    {
        $this->assertStringNotContainsString(
            'Access check',
            $this->html($this->simulate(self::SP_THREE, self::STUDENT)),
        );
    }


    public function testAResultOffersTheDownloadAndAnEmptyFormDoesNot(): void
    {
        $this->assertStringNotContainsString('name="download"', $this->html($this->get()));
        $this->assertStringContainsString(
            'name="download"',
            $this->html($this->simulate(self::SP_THREE, self::STUDENT)),
        );
    }


    public function testTheDownloadIsAYamlCaseBuiltFromTheSubmittedForm(): void
    {
        $response = $this->simulate(self::SP_THREE, self::STUDENT, ['download' => '1']);

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertNotInstanceOf(Template::class, $response);
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.yaml', (string) $response->headers->get('Content-Disposition'));
        $yaml = (string) $response->getContent();
        $this->assertStringContainsString('sp: \'' . self::SP_THREE . '\'', $yaml);
        $this->assertStringContainsString('uid: [student01]', $yaml);
        $this->assertStringContainsString('mail: [student01@alumni.example.org]', $yaml);
    }


    public function testTheDownloadedCaseExpectsWhatTheSimulationReleased(): void
    {
        $yaml = (string) $this->simulate(self::SP_THREE, self::STUDENT, ['download' => '1'])->getContent();

        $cases = $this->casesIn($yaml);

        $this->assertCount(1, $cases);
        $this->assertSame(self::SP_THREE, $cases[0]->spEntityId);
        $this->assertEquals([
            'uid' => ['student01'],
            'mail' => ['student01@example.org'],
            'givenName' => ['Ana'],
            'sn' => ['Example'],
        ], $cases[0]->attributes);
        $this->assertSame('student01', $cases[0]->expected['uid'][0]);
        $this->assertSame(['student01@alumni.example.org'], $cases[0]->expected['mail']);
        $this->assertArrayNotHasKey('givenName', $cases[0]->expected);
    }


    public function testTheDownloadedFilePassesTheRunnerAgainstTheSameInstallation(): void
    {
        $yaml = (string) $this->simulate(self::SP_THREE, self::STUDENT, ['download' => '1'])->getContent();
        $path = $this->casesFile($yaml);

        $runner = CaseRunner::forInstallation(self::INSTALLATION . '/config', self::INSTALLATION . '/metadata');
        $results = $runner->runPath($path);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]->passed(), $results[0]->failureMessage());
    }


    public function testTheDownloadedFileFailsTheRunnerWhenTheChainChanges(): void
    {
        $yaml = (string) $this->simulate(self::SP_THREE, self::STUDENT, ['download' => '1'])->getContent();
        $path = $this->casesFile(str_replace('student01@alumni.example.org', 'other@example.org', $yaml));

        $runner = CaseRunner::forInstallation(self::INSTALLATION . '/config', self::INSTALLATION . '/metadata');

        $this->assertFalse($runner->runPath($path)[0]->passed());
    }


    public function testTheDownloadRequiresAValidToken(): void
    {
        $this->expectException(BadRequest::class);

        $this->controller()->index(Request::create('/', 'POST', [
            'csrf' => 'wrong',
            'sp' => self::SP_THREE,
            'download' => '1',
        ]));
    }


    public function testNothingIsDownloadedWhenTheChainFailsOrCannotBeBuilt(): void
    {
        foreach (['https://sp-throws.example.org/sp', 'https://sp-broken-load.example.org/sp'] as $sp) {
            $response = $this->simulate($sp, self::STUDENT, ['download' => '1']);

            $this->assertInstanceOf(Template::class, $response, $sp);
            $this->assertStringNotContainsString('name="download"', $response->getContents(), $sp);
        }
    }


    public function testTheDownloadWithoutAnSpAsksForOne(): void
    {
        $response = $this->simulate('', self::STUDENT, ['download' => '1']);

        $this->assertStringContainsString('Pick a service provider.', $this->html($response));
    }


    public function testPastedJsonFillsTheRowsWithoutRunningTheChain(): void
    {
        $json = '{"uid": ["student01"], "eduPersonAffiliation": ["student", "member"]}';

        $html = $this->html($this->simulate(self::SP_THREE, [], ['paste' => $json, 'fill' => 'paste']));

        $this->assertMatchesRegularExpression('#name="attributes\[0\]\[name\]" value="uid"#', $html);
        $this->assertMatchesRegularExpression('#value="uid".*?>student01</textarea>#s', $html);
        $this->assertMatchesRegularExpression(
            '#value="eduPersonAffiliation".*?>student\nmember</textarea>#s',
            $html,
        );
        $this->assertStringNotContainsString('Released attributes', $html);
    }


    public function testPastedYamlFillsTheRows(): void
    {
        $yaml = "mail:\n  - student01@example.org\nuid: [student01]\n";

        $html = $this->html($this->simulate(self::SP_THREE, [], ['paste' => $yaml, 'fill' => 'paste']));

        $this->assertMatchesRegularExpression('#value="mail".*?>student01@example\.org</textarea>#s', $html);
        $this->assertMatchesRegularExpression('#value="uid".*?>student01</textarea>#s', $html);
    }


    public function testPastedAttributesReplaceTheRowsEntered(): void
    {
        $html = $this->html($this->simulate(
            self::SP_THREE,
            [['givenName', 'Ana']],
            ['paste' => '{"uid": ["student01"]}', 'fill' => 'paste'],
        ));

        $this->assertStringNotContainsString('value="givenName"', $html);
    }


    public function testPastedTextThatIsNotJsonOrYamlGivesAClearErrorAndKeepsTheRows(): void
    {
        $html = $this->html($this->simulate(
            self::SP_THREE,
            [['givenName', 'Ana']],
            ['paste' => "uid: [unclosed\n  - : -", 'fill' => 'paste'],
        ));

        $this->assertStringContainsString('The pasted text is not valid JSON or YAML.', $html);
        $this->assertStringContainsString('value="givenName"', $html);
    }


    public function testPastedAttributesMustMapNamesToListsOfValues(): void
    {
        foreach (['["a", "b"]', '{"uid": {"x": "y"}}', '{"uid": [["nested"]]}', '{"uid": "student01"}'] as $paste) {
            $html = $this->html($this->simulate(self::SP_THREE, [], ['paste' => $paste, 'fill' => 'paste']));

            $this->assertStringContainsString(
                'Pasted attributes must map each attribute name to a list of values.',
                $html,
                $paste,
            );
            $this->assertStringNotContainsString('value="uid"', $html, $paste);
        }
    }


    public function testPastedYamlTagsThatBuildPhpObjectsAreNotEvaluated(): void
    {
        $html = $this->html($this->simulate(self::SP_THREE, [], [
            'paste' => 'uid: [!php/const PHP_VERSION]',
            'fill' => 'paste',
        ]));

        $this->assertStringNotContainsString(PHP_VERSION, $html);
    }


    public function testTheSimulatorListsTheFixturesOfTheConfiguredCases(): void
    {
        $html = $this->html($this->get([], ['cases.path' => self::USERS]));

        $this->assertMatchesRegularExpression('#<option value="users\.yaml: student"[^>]*>student</option>#', $html);
        $this->assertMatchesRegularExpression('#<option value="users\.yaml: staff"[^>]*>staff</option>#', $html);
    }


    public function testWithoutCasesPathThereAreNoFixtureOptions(): void
    {
        $html = $this->html($this->get());

        $this->assertStringNotContainsString('data-urt-fixture', $html);
    }


    public function testTheInputColumnSitsBesideTheResultWithOnePrimaryButton(): void
    {
        $html = $this->html($this->get());

        $this->assertMatchesRegularExpression('#<div class="urt-sim">\s*<form class="urt-panel"#', $html);
        $this->assertMatchesRegularExpression('#<div class="urt-result"#', $html);
        $this->assertSame(1, substr_count($html, 'urt-btn--primary'));
        $this->assertMatchesRegularExpression('#urt-btn--primary[^>]*>Simulate</button>#', $html);
    }


    public function testWithoutJavascriptTheFormHasSpareRowsAndJavascriptCanAddAndRemoveRows(): void
    {
        $html = $this->html($this->get());

        $this->assertSame(3, substr_count($html, 'class="urt-row"'));
        $this->assertStringContainsString('data-urt-add-row', $html);
        $this->assertStringContainsString('data-urt-remove-row', $html);
        $this->assertStringContainsString('data-urt-rows="', $html);
    }


    public function testExampleUsersAreOptionsGroupedByFileCarryingTheirAttributes(): void
    {
        $html = $this->html($this->get([], ['cases.path' => self::USERS]));

        $this->assertMatchesRegularExpression(
            '#<select[^>]* name="fixture"[^>]*>.*<optgroup label="users\.yaml">\s*<option value="users\.yaml: student"'
            . ' data-urt-fixture="[^"]*&quot;uid&quot;:\[&quot;student01&quot;\][^"]*">student</option>#s',
            $html,
        );
    }


    public function testFillingAnExampleUserWithoutJavascriptFillsTheRowsAndKeepsItPicked(): void
    {
        $response = $this->controller(['cases.path' => self::USERS])->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'fill' => 'fixture',
            'fixture' => 'users.yaml: student',
        ]));
        $html = $this->html($response);

        $this->assertMatchesRegularExpression('#value="uid".*?>student01</textarea>#s', $html);
        $this->assertMatchesRegularExpression(
            '#<option value="users\.yaml: student"[^>]* selected="selected">#',
            $html,
        );
        $this->assertStringNotContainsString('Released attributes', $html);
    }


    public function testSimulatingWithAnExampleUserPickedRunsTheChainOnThePostedRows(): void
    {
        $response = $this->controller(['cases.path' => self::USERS])->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => self::SP_THREE,
            'fixture' => 'users.yaml: staff',
            'attributes' => [['name' => 'uid', 'values' => 'student01']],
        ]));
        $html = $this->html($response);

        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--same" data-attribute="uid">(?:(?!</li>).)*student01#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression('#>staff01</textarea>#', $html);
        $this->assertDoesNotMatchRegularExpression('#data-attribute="uid">(?:(?!</li>).)*staff01#s', $html);
    }


    public function testAPasteFillUnpicksTheExampleUser(): void
    {
        $response = $this->controller(['cases.path' => self::USERS])->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'fill' => 'paste',
            'paste' => '{"uid": ["pasted01"]}',
            'fixture' => 'users.yaml: student',
        ]));
        $html = $this->html($response);

        $this->assertMatchesRegularExpression('#<textarea[^>]*>pasted01</textarea>#', $html);
        $this->assertDoesNotMatchRegularExpression('#<option value="users[^>]* selected="selected"#', $html);
    }


    public function testTheInputColumnHasNoExplanatoryCopy(): void
    {
        $html = $this->html($this->get([], ['cases.path' => self::USERS]));

        foreach (['Submit to get more empty rows', 'Or paste attributes', 'Or load a shared user fixture'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
        $this->assertStringContainsString('name="fill" value="paste"', $html);
        $this->assertStringContainsString('data-urt-paste', $html);
    }


    public function testTheFillButtonSubmitsThePasteToTheServerWhenTheScriptLeavesIt(): void
    {
        $html = $this->html($this->get(['sp' => self::SP_THREE]));

        $this->assertMatchesRegularExpression(
            '#<button type="submit" name="fill" value="paste"[^>]*data-urt-paste-fill="1"#',
            $html,
        );
    }


    public function testTheInputColumnIsInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->get([], ['cases.path' => self::USERS]));

        $this->assertStringContainsString('Usuario de ejemplo', $html);
        $this->assertStringContainsString('+ Añadir atributo', $html);
        $this->assertStringContainsString('Pegar JSON / YAML', $html);
        $this->assertMatchesRegularExpression('#urt-btn--primary[^>]*>Simular</button>#', $html);
    }


    public function testPickingAFixtureLoadsItsAttributesIntoTheForm(): void
    {
        $html = $this->html($this->fillFromFixture('users.yaml: student'));

        $this->assertMatchesRegularExpression('#value="uid".*?>student01</textarea>#s', $html);
        $this->assertMatchesRegularExpression('#value="mail".*?>student01@example\.org</textarea>#s', $html);
        $this->assertMatchesRegularExpression(
            '#value="eduPersonAffiliation".*?>student\nmember</textarea>#s',
            $html,
        );
        $this->assertStringNotContainsString('Released attributes', $html);
    }


    public function testAFixtureThatIsNotInTheCasesIsRejected(): void
    {
        $html = $this->html($this->fillFromFixture('users.yaml: nobody'));

        $this->assertStringContainsString('That fixture does not exist.', $html);
        $this->assertStringNotContainsString('value="uid"', $html);
    }


    public function testACasesPathThatCannotBeReadIsReportedInsteadOfListingFixtures(): void
    {
        $html = $this->html($this->get([], ['cases.path' => '/nonexistent/cases']));

        $this->assertStringContainsString('does not exist', $html);
    }


    public function testFixtureAndPasteFormsRequireAValidToken(): void
    {
        $this->expectException(BadRequest::class);

        $this->controller(['cases.path' => self::USERS])->index(Request::create('/', 'POST', [
            'csrf' => 'wrong',
            'fill' => 'fixture',
            'fixture' => 'users.yaml: student',
        ]));
    }


    public function testThePageIsRenderedInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->simulate(self::SP_THREE, self::STUDENT));

        $this->assertStringContainsString('<title>Simulador de atributos</title>', $html);
        $this->assertStringContainsString('Acceso permitido', $html);
    }


    public function testEveryTemplateMessageIsInTheCatalogue(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../templates/simulate.twig')
            . (string) file_get_contents(__DIR__ . '/../../../templates/includes/input-fields.twig')
            . (string) file_get_contents(__DIR__ . '/../../../templates/includes/result.twig');
        preg_match_all("/'((?:[^'\\\\]|\\\\.)+)'\|trans/", $source, $matches);
        $used = array_map(stripslashes(...), $matches[1]);
        $po = (string) file_get_contents(__DIR__ . '/../../../locales/es/LC_MESSAGES/ucoreleasetest.po');
        preg_match_all('/^msgid "(.+)"$/m', $po, $ids);

        $this->assertNotSame([], $used);
        $this->assertSame([], array_values(array_diff($used, array_map(stripcslashes(...), $ids[1]))));
    }


    public function testTheFilterTestOffersTheFiltersOfTheChainOfTheSpPicked(): void
    {
        $html = $this->html($this->getFilter(['sp' => self::SP_THREE]));

        $this->assertMatchesRegularExpression(
            '#<option value="55@' . preg_quote(self::SP_THREE, '#') . '">[^<]*core:AttributeAlter \(55\)#',
            $html,
        );
        $this->assertMatchesRegularExpression('#<option value="50@authproc\.idp">[^<]*core:AttributeAdd \(50\)#', $html);
        $this->assertStringContainsString('name="filter"', $html);
        $this->assertStringContainsString('name="config"', $html);
    }


    public function testTheFilterTestAsksForAnSpBeforeOfferingFilters(): void
    {
        $html = $this->html($this->getFilter());

        $this->assertStringNotContainsString('name="filter"', $html);
        $this->assertStringNotContainsString('name="csrf"', $html);
    }


    public function testAFilterRunShowsTheVerdictAndTheAttributesAsADiffInTheSharedResult(): void
    {
        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, ['filter' => '55@' . self::SP_THREE]));

        $this->assertStringContainsString('<div class="urt-sim">', $html);
        $this->assertMatchesRegularExpression('#urt-verdict--ok.*?Filter run#s', $html);
        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--chg" data-attribute="mail">(?:(?!</li>).)*'
            . '<code class="urt-val urt-val--old">student01@example\.org</code>'
            . ' <code class="urt-val">student01@alumni\.example\.org</code></span></li>#s',
            $html,
        );
        $this->assertMatchesRegularExpression('#urt-diff--same" data-attribute="givenName"#', $html);
        $this->assertStringNotContainsString('data-attribute="chainOrder"', $html);
    }


    public function testTheFilterResultHasTheTabsAttributesAndTraceAndNoSamlAssertion(): void
    {
        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, ['filter' => '55@' . self::SP_THREE]));

        $this->assertMatchesRegularExpression(
            '#data-urt-tab="released"[^>]*>Attributes <span class="urt-count">4</span>.*?data-urt-tab="trace"[^>]*>Trace<#s',
            $html,
        );
        $this->assertStringNotContainsString('data-urt-tab="saml"', $html);
        $this->assertStringNotContainsString('SAML assertion', $html);
    }


    public function testTheTraceOfAFilterTestIsOneStepOfTheFilterTested(): void
    {
        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, ['filter' => '55@' . self::SP_THREE]));

        $this->assertSame(1, preg_match_all('#<li class="urt-step #', $html));
        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^>]*><span class="urt-prio">55</span>.*?urt-diff--chg#s',
            $html,
        );
    }


    public function testTheTallyChipsCountWhatTheFilterAddedChangedAndRemoved(): void
    {
        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, ['filter' => '55@' . self::SP_THREE]));

        $this->assertMatchesRegularExpression('#urt-tchip--chg"[^>]*data-urt-diff-filter="chg"[^>]*>~1</button>#', $html);
        $this->assertMatchesRegularExpression(
            '#urt-tchip--add"[^>]*data-urt-diff-filter="add"[^>]*disabled="disabled"[^>]*>\+0</button>#',
            $html,
        );
    }


    public function testAFilterTestHasTheSimulatorInputColumnWithExampleUsersAndPastedAttributes(): void
    {
        $html = $this->html($this->getFilter(['sp' => self::SP_THREE], ['cases.path' => self::USERS]));

        $this->assertMatchesRegularExpression(
            '#<option value="users\.yaml: student"'
            . ' data-urt-fixture="[^"]*&quot;uid&quot;:\[&quot;student01&quot;\][^"]*"#',
            $html,
        );
        $this->assertStringContainsString('data-urt-add-row="1"', $html);
        $this->assertStringContainsString('data-urt-paste="1"', $html);
        $this->assertStringNotContainsString('Submit to get more empty rows', $html);
    }


    public function testAnExampleUserFillsTheFilterTestRowsWithoutRunningTheFilter(): void
    {
        $response = $this->controller(['cases.path' => self::USERS])->filter(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => self::SP_THREE,
            'filter' => '55@' . self::SP_THREE,
            'fill' => 'fixture',
            'fixture' => 'users.yaml: student',
        ]));
        $html = $this->html($response);

        $this->assertMatchesRegularExpression('#<textarea[^>]*>student01</textarea>#', $html);
        $this->assertStringNotContainsString('urt-verdict', $html);
    }


    public function testPastedAttributesFillTheFilterTestRows(): void
    {
        $html = $this->html($this->controller()->filter(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => self::SP_THREE,
            'fill' => 'paste',
            'paste' => 'uid: [pasted01]',
        ])));

        $this->assertStringContainsString('value="uid"', $html);
        $this->assertMatchesRegularExpression('#<textarea[^>]*>pasted01</textarea>#', $html);
    }


    public function testTheTestLinkOfARuleCardOpensTheFilterTestWithTheFilterPicked(): void
    {
        $html = $this->html($this->getFilter(['sp' => self::SP_THREE, 'filter' => '55@' . self::SP_THREE]));

        $this->assertMatchesRegularExpression(
            '#<option value="55@' . preg_quote(self::SP_THREE, '#') . '" selected>#',
            $html,
        );
        $this->assertStringContainsString('class="urt-sim"', $html);
    }


    public function testAFilterThatDoesNotRunInTheSimulationIsReportedAsNotRun(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "consent:Consent"}',
        ]));

        $this->assertMatchesRegularExpression('#urt-verdict--off.*?Filter not run#s', $html);
    }


    /**
     * @return array<string, array{string, string}>
     */
    public static function quietFilterTests(): array
    {
        return [
            'no changes' => [self::SP_THREE, '55@' . self::SP_THREE],
            'precondition false' => [self::SP_THREE, '87@' . self::SP_THREE],
            'skipped' => ['https://sp-four.example.org/sp', '85@https://sp-four.example.org/sp'],
        ];
    }


    #[DataProvider('quietFilterTests')]
    public function testTheOnlyStepOfAFilterTestIsAlwaysShown(string $sp, string $filter): void
    {
        $html = $this->html($this->submitFilter($sp, [['mail', 'a@other.org']], ['filter' => $filter]));

        $this->assertStringContainsString('data-urt-quiet="1"', $html);
        $this->assertStringNotContainsString('urt-trace-bar', $html);
        $this->assertStringContainsString('<ol class="urt-trace urt-trace--all">', $html);
    }


    public function testAnAuthorizeFilterTestedAloneReportsAccessAllowed(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, [['eduPersonAffiliation', 'staff']], [
            'config' => '{"class": "authorize:Authorize", "eduPersonAffiliation": ["/^staff$/"]}',
        ]));

        $this->assertMatchesRegularExpression('#urt-verdict--ok.*?Access allowed#s', $html);
        $this->assertStringNotContainsString('Filter run', $html);
    }


    public function testAnAuthorizeFilterTestedAloneReportsAccessDeniedAndNamesTheFailedAttribute(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, [['eduPersonAffiliation', 'student']], [
            'config' => '{"class": "authorize:Authorize", "eduPersonAffiliation": ["/^staff$/"]}',
        ]));

        $this->assertMatchesRegularExpression('#urt-verdict--err.*?Access denied.*?eduPersonAffiliation#s', $html);
    }


    public function testAFilterThatDoesNotLoadIsACompactErrorCardUnderTheVerdict(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "nomodule:NoSuchFilter"}',
        ]));

        $this->assertMatchesRegularExpression(
            '#urt-verdict--err.*?The filter does not load.*?<article class="urt-card[^"]*urt-card--err#s',
            $html,
        );
        $this->assertStringContainsString('No module named &#039;nomodule&#039; has been installed.', $html);
        $this->assertStringNotContainsString('urt-tabs urt-tabs--sub', $html);
    }


    public function testAPastedJsonFilterRunsAlone(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "core:AttributeAdd", "marker": ["yes"]}',
        ]));

        $this->assertMatchesRegularExpression(
            '#<span class="urt-prio">0</span>.*?core:AttributeAdd.*?urt-diff--add.*?marker.*?yes.*?</li>#s',
            $html,
        );
        $this->assertMatchesRegularExpression('#data-attribute="marker".*?<code class="urt-val">yes</code>#s', $html);
        $this->assertStringContainsString('>{&quot;class&quot;: &quot;core:AttributeAdd&quot;', $html);
    }


    public function testAPastedYamlFilterRunsAlone(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => "class: core:AttributeCopy\nuid: copiedUid\n",
        ]));

        $this->assertMatchesRegularExpression('#data-attribute="copiedUid".*?<code class="urt-val">student01</code>#s', $html);
    }


    public function testAPastedConfigTakesPrecedenceOverThePickedFilter(): void
    {
        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, [
            'filter' => '55@' . self::SP_THREE,
            'config' => '{"class": "core:AttributeAdd", "marker": ["yes"]}',
        ]));

        $this->assertStringContainsString('data-attribute="marker"', $html);
        $this->assertStringNotContainsString('alumni.example.org', $html);
    }


    public function testAPastedConfigThatIsNotJsonOrYamlIsRejectedAndNothingRuns(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, ['config' => "class: [unclosed\n"]));

        $this->assertStringContainsString('The pasted filter is not valid JSON or YAML', $html);
        $this->assertStringNotContainsString('urt-verdict', $html);
    }


    public function testAPastedConfigWithoutAClassIsRejected(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, ['config' => '{"marker": ["yes"]}']));

        $this->assertStringContainsString('The pasted filter needs a class', $html);
        $this->assertStringNotContainsString('urt-verdict', $html);
    }


    public function testPastedYamlTagsThatBuildPhpObjectsOrConstantsAreNotEvaluated(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => "class: core:AttributeAdd\nmarker: !php/const PHP_VERSION\n",
        ]));

        $this->assertStringNotContainsString(PHP_VERSION, $html);
    }


    public function testNeitherAPickedNorAPastedFilterAsksForOne(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, []));

        $this->assertStringContainsString('Pick a filter or paste one.', $html);
        $this->assertStringNotContainsString('urt-verdict', $html);
    }


    public function testAPickedFilterThatIsNoLongerInTheChainIsRejected(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, ['filter' => '1@nowhere']));

        $this->assertStringContainsString('Pick a filter or paste one.', $html);
    }


    public function testASingleFilterOnTheSkipListIsMarkedSkippedWithTheReason(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => '{"class": "consent:Consent"}',
        ]));

        $this->assertMatchesRegularExpression('#Interactive: it redirects the user[^"]*">Skipped when simulating#s', $html);
    }


    public function testASingleFilterThatFailsShowsItsErrorAndTheAttributesItReceived(): void
    {
        $html = $this->html($this->submitFilter(self::SP_ONE, self::STUDENT, [
            'config' => (string) json_encode(['class' => ThrowingFilter::class]),
        ]));

        $this->assertMatchesRegularExpression(
            '#urt-verdict--err.*?The filter fails.*?Failed.*?The filter failed.*?Attributes received.*?student01#s',
            $html,
        );
    }


    public function testTheFilterTestInputIsKeptAfterSubmit(): void
    {
        $html = $this->html($this->submitFilter(self::SP_TWO, [['eduPersonAffiliation', "staff\nmember"]], [
            'config' => '{"class": "x<y"}',
        ]));

        $this->assertStringContainsString('value="eduPersonAffiliation"', $html);
        $this->assertMatchesRegularExpression('#<textarea[^>]*>staff\nmember</textarea>#', $html);
        $this->assertStringContainsString('{&quot;class&quot;: &quot;x&lt;y&quot;}</textarea>', $html);
    }


    public function testAFilterTestPostWithoutAValidTokenIsRejected(): void
    {
        $request = Request::create('/', 'POST', ['csrf' => 'forged', 'sp' => self::SP_ONE, 'config' => '{}']);

        $this->expectException(BadRequest::class);

        $this->controller()->filter($request);
    }


    public function testTheFilterTestOfAnUnknownSpIsNotFound(): void
    {
        $this->expectException(NotFound::class);

        $this->submitFilter('https://typo.example.org/sp', self::STUDENT, ['config' => '{"class": "core:AttributeAdd"}']);
    }


    public function testTheFilterTestRequiresTheAdminLogin(): void
    {
        $auth = $this->createMock(Utils\Auth::class);
        $auth->expects($this->once())->method('requireAdmin')->willThrowException(new SspException('Not admin'));

        $this->expectException(SspException::class);

        $this->getFilter([], [], $auth);
    }


    public function testTheModuleMasterSwitchTurnsTheFilterTestOff(): void
    {
        $this->expectException(NotFound::class);

        $this->getFilter([], ['enabled' => false]);
    }


    public function testTheFilterTestHonoursTheIpRestriction(): void
    {
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']);

        $response = $this->controller(['allowed.ips' => ['10.0.0.0/8']])->filter($request);

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }


    public function testTheFilterTestIsRenderedInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->submitFilter(self::SP_THREE, self::STUDENT, ['filter' => '55@' . self::SP_THREE]));

        $this->assertStringContainsString('Probar un filtro', $html);
        $this->assertStringContainsString('Filtro ejecutado', $html);
        $this->assertStringContainsString('>Atributos <', $html);
        $this->assertStringContainsString('>Traza<', $html);
    }


    public function testTheSimulatorAndTheFilterTestLinkToEachOther(): void
    {
        $this->assertStringContainsString(
            'ucoreleasetest/simulate/filter?sp=' . urlencode(self::SP_TWO) . '"',
            $this->html($this->get(['sp' => self::SP_TWO])),
        );
        $this->assertStringContainsString(
            'ucoreleasetest/simulate?sp=' . urlencode(self::SP_TWO) . '"',
            $this->html($this->getFilter(['sp' => self::SP_TWO])),
        );
    }


    public function testEveryFilterTestTemplateMessageIsInTheCatalogue(): void
    {
        $po = (string) file_get_contents(__DIR__ . '/../../../locales/es/LC_MESSAGES/ucoreleasetest.po');
        preg_match_all('/^msgid "(.+)"$/m', $po, $ids);
        $known = array_map(stripcslashes(...), $ids[1]);
        $files = [
            'simulate-filter.twig',
            'includes/result.twig',
            'includes/filter-card.twig',
            'includes/trace.twig',
            'includes/attribute-rows.twig',
            'includes/authorize.twig',
        ];
        foreach ($files as $file) {
            $source = (string) file_get_contents(__DIR__ . '/../../../templates/' . $file);
            preg_match_all("/'((?:[^'\\\\]|\\\\.)+)'\|trans/", $source, $matches);
            $used = array_map(stripslashes(...), $matches[1]);

            $this->assertNotSame([], $used, $file);
            $this->assertSame([], array_values(array_diff($used, $known)), $file);
        }
    }


    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $moduleConfig
     */
    private function getFilter(array $query = [], array $moduleConfig = [], ?Utils\Auth $auth = null): Response
    {
        return $this->controller($moduleConfig, $auth)->filter(Request::create('/', 'GET', $query));
    }


    /**
     * @param list<array{string, string}> $rows Attribute name and values, one per line
     * @param array<string, mixed> $extra The picked filter and the pasted configuration
     */
    private function submitFilter(string $sp, array $rows, array $extra): Response
    {
        $attributes = [];
        foreach ($rows as [$name, $values]) {
            $attributes[] = ['name' => $name, 'values' => $values];
        }

        return $this->controller()->filter(Request::create('/', 'POST', $extra + [
            'csrf' => $this->token()->value(),
            'sp' => $sp,
            'attributes' => $attributes,
        ]));
    }


    /**
     * @return list<\SimpleSAML\Module\ucoreleasetest\ReleaseCase\ReleaseCase>
     */
    private function casesIn(string $yaml): array
    {
        return CaseFile::casesIn($this->casesFile($yaml));
    }


    private function casesFile(string $yaml): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'simulation');
        $this->tempFiles[] = $path;
        file_put_contents($path, $yaml);

        return $path;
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


    private function token(): CsrfToken
    {
        return new CsrfToken('fixture-secret', 'fixture-session');
    }


    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $moduleConfig
     */
    private function get(array $query = [], array $moduleConfig = [], ?Utils\Auth $auth = null): Response
    {
        return $this->controller($moduleConfig, $auth)->index(Request::create('/', 'GET', $query));
    }


    public function testTheTraceAndTheSentDiffMarkWhatARealLoginWouldNotRepeat(): void
    {
        $html = $this->html($this->simulateRandom());

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^"]*"[^>]*data-urt-unreproducible="1"[^>]*><span class="urt-prio">70</span>'
            . '(?:(?!<li class="urt-step).)*urt-badge--warn" title="A random value per login\.">Not reproducible#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '#data-urt-unreproducible="1"[^>]*><span class="urt-prio">71</span>#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<li class="urt-diff urt-diff--add" data-attribute="loginToken">(?:(?!</li>).)*'
            . '<span class="urt-example" title="A random value per login\.">Example</span>#s',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '#data-attribute="fixed">(?:(?!</li>).)*urt-example#s',
            $html,
        );
    }


    public function testANonReproducibleStepThatChangesNoAttributeIsNotHiddenAsQuiet(): void
    {
        $html = $this->html($this->simulateRandom());

        $this->assertMatchesRegularExpression(
            '#<li class="urt-step[^"]*"[^>]*data-urt-unreproducible="1"[^>]*><span class="urt-prio">72</span>#',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '#data-urt-quiet="1"[^>]*><span class="urt-prio">72</span>#',
            $html,
        );
    }


    public function testTheNonReproducibleMarkIsInSpanish(): void
    {
        $this->useLanguage('es');

        $html = $this->html($this->simulateRandom());

        $this->assertStringContainsString('No reproducible', $html);
        $this->assertMatchesRegularExpression('#class="urt-example"[^>]*>Ejemplo<#', $html);
    }


    private function simulateRandom(): Response
    {
        $controller = $this->controller(
            ['nonreproducible.add' => [RandomLoginToken::class => 'A random value per login.']],
        );

        return $controller->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'sp' => 'https://sp-random.example.org/sp',
            'attributes' => [['name' => 'uid', 'values' => 'student01']],
        ]));
    }


    /**
     * @param list<array{string, string}> $rows Attribute name and values, one per line
     * @param array<string, mixed> $extra
     */
    private function simulate(string $sp, array $rows, array $extra = []): Response
    {
        $attributes = [];
        foreach ($rows as [$name, $values]) {
            $attributes[] = ['name' => $name, 'values' => $values];
        }
        $request = Request::create('/', 'POST', $extra + [
            'csrf' => $this->token()->value(),
            'sp' => $sp,
            'attributes' => $attributes,
        ]);

        return $this->controller()->index($request);
    }


    private function fillFromFixture(string $fixture): Response
    {
        return $this->controller(['cases.path' => self::USERS])->index(Request::create('/', 'POST', [
            'csrf' => $this->token()->value(),
            'fill' => 'fixture',
            'fixture' => $fixture,
        ]));
    }


    private function html(Response $response): string
    {
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertInstanceOf(Template::class, $response);

        return $response->getContents();
    }


    /**
     * @param array<string, mixed> $moduleConfig
     */
    private function controller(array $moduleConfig = [], ?Utils\Auth $auth = null): SimulatorController
    {
        return new SimulatorController(
            Configuration::getInstance(),
            $auth ?? $this->createStub(Utils\Auth::class),
            new Menu(),
            $moduleConfig,
            $this->token(),
        );
    }


    private function format(string $urn, string $short): string
    {
        return '<code title="' . preg_quote($urn, '#') . '">' . $short . '</code>';
    }


    public function testRequesterIdsEnteredOnePerLineReachTheChainAndStayInTheForm(): void
    {
        $sp = 'https://sp-requester.example.org/sp';
        $requesters = "https://other.example.edu/sp\n\n https://proxied.example.edu/sp \n";

        $html = $this->html($this->simulate($sp, self::STUDENT, ['requesterIds' => $requesters]));

        $this->assertMatchesRegularExpression('#data-attribute="proxied"#', $html);
        $this->assertMatchesRegularExpression(
            '#<textarea[^>]*name="requesterIds"[^>]*>'
            . 'https://other\.example\.edu/sp\nhttps://proxied\.example\.edu/sp</textarea>#',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '#data-attribute="proxied"#',
            $this->html($this->simulate($sp, self::STUDENT)),
        );
    }


    public function testTheDownloadedCaseCarriesTheRequesterIdsAndPassesTheRunner(): void
    {
        $yaml = (string) $this->simulate('https://sp-requester.example.org/sp', self::STUDENT, [
            'requesterIds' => 'https://proxied.example.edu/sp',
            'download' => '1',
        ])->getContent();

        $cases = $this->casesIn($yaml);
        $this->assertSame(['https://proxied.example.edu/sp'], $cases[0]->requesterIds);
        $this->assertSame(['yes'], $cases[0]->expected['proxied'] ?? null);
        $runner = CaseRunner::forInstallation(self::INSTALLATION . '/config', self::INSTALLATION . '/metadata');
        $results = $runner->runPath($this->casesFile($yaml));
        $this->assertTrue($results[0]->passed(), $results[0]->failureMessage());
    }
}
