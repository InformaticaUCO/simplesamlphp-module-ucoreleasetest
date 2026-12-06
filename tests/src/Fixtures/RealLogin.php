<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest\Fixtures;

use LogicException;
use ReflectionMethod;
use SimpleSAML\Auth\State;
use SimpleSAML\Configuration;
use SimpleSAML\Error\Exception as SspException;
use SimpleSAML\IdP;
use SimpleSAML\Metadata\MetaDataStorageHandler;
use SimpleSAML\Module\saml\IdP\SAML2;
use SimpleSAML\Module\ucoreleasetest\Engine\SkipList;
use SimpleSAML\Session;
use Throwable;

use function array_key_first;
use function define;
use function defined;
use function is_array;
use function is_string;
use function microtime;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_contains;

/**
 * A login through SimpleSAMLphp's own IdP: the state SAML2 IdP builds for a plain AuthnRequest, then
 * IdP::handleAuthenticationRequest, the authsource and the real ProcessingChain, up to the response.
 */
final class RealLogin
{
    public const string RELEASED = 'released';

    public const string DENIED = 'denied';

    public const string FAILED = 'failed';


    /**
     * @param array<string, mixed> $attributes
     */
    private function __construct(
        public readonly string $outcome,
        public readonly array $attributes = [],
        public readonly string $error = '',
        public readonly ?string $nameIdFormat = null,
        public readonly ?string $nameIdValue = null,
    ) {
    }


    /**
     * Filters the module skips are taken out of the SP's chain, since the simulation leaves them out by design.
     *
     * @param array<string, mixed> $attributes What the authsource returns for the user
     */
    public static function as(string $spEntityId, array $attributes): self
    {
        // A denial redirects to the forbidden page and calls exit without it
        if (!defined('SIMPLESAMLPHP_TEST_NOEXIT')) {
            define('SIMPLESAMLPHP_TEST_NOEXIT', true);
        }
        // The request reaches the IdP's SSO endpoint: the forbidden redirect and the session use it
        $server = $_SERVER;
        $_SERVER = [
            ...$_SERVER,
            'HTTP_HOST' => 'idp.example.org',
            'HTTPS' => 'on',
            'SERVER_PORT' => '443',
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/simplesaml/module.php/saml/idp/singleSignOnService',
        ];
        FixtureUserSource::$attributes = $attributes;
        $metadata = MetaDataStorageHandler::getMetadataHandler();
        $idp = IdP::getById('saml2:' . (string) array_key_first($metadata->getList('saml20-idp-hosted')));
        // A first login: the IdP keeps its authsource, and with it the session, between logins
        $session = Session::getSessionFromRequest();
        $authority = $idp->getConfig()->getString('auth');
        if ($session->isValid($authority)) {
            $session->doLogout($authority);
        }

        $spConfig = $metadata->getMetaDataConfig($spEntityId, 'saml20-sp-remote');
        $spMetadata = $spConfig->toArray();
        if (is_array($spMetadata['authproc'] ?? null)) {
            $skipList = SkipList::fromConfiguration(Configuration::loadFromArray([]));
            foreach ($spMetadata['authproc'] as $priority => $filter) {
                $class = is_string($filter) ? $filter : (is_array($filter) ? $filter['class'] ?? '' : '');
                if (is_string($class) && $skipList->reasonFor($class) !== null) {
                    unset($spMetadata['authproc'][$priority]);
                }
            }
        }
        $acs = $spConfig->getDefaultEndpoint('AssertionConsumerService', [
            'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
        ]);
        if (!is_array($acs)) {
            throw new LogicException(sprintf('The SP %s has no HTTP-POST AssertionConsumerService.', $spEntityId));
        }

        // As SAML2::receiveAuthnRequest builds it for an AuthnRequest with no NameIDPolicy, Scoping or ACS
        $state = [
            'Responder' => [self::class, 'responded'],
            State::EXCEPTION_HANDLER_FUNC => [self::class, 'failed'],
            'SPMetadata' => $spMetadata,
            'saml:RelayState' => null,
            'saml:RequestId' => '_fixture-request',
            'saml:IDPList' => $spConfig->getOptionalArrayizeString('IDPList', []),
            'saml:ProxyCount' => $spConfig->getOptionalInteger('ProxyCount', null),
            'saml:RequesterID' => [],
            'ForceAuthn' => $spConfig->getOptionalBoolean('ForceAuthn', false),
            'isPassive' => false,
            'saml:ConsumerURL' => $acs['Location'],
            'saml:Binding' => $acs['Binding'],
            'saml:NameIDFormat' => null,
            'saml:AllowCreate' => false,
            'saml:Extensions' => [],
            'saml:AuthnRequestReceivedAt' => microtime(true),
            'saml:RequestedAuthnContext' => null,
        ];

        ob_start();
        try {
            $idp->handleAuthenticationRequest($state);
            $outcome = new self(self::FAILED, error: 'The IdP returned without a response');
        } catch (LoginEnded $ended) {
            $outcome = $ended->outcome;
        } catch (Throwable $e) {
            $outcome = new self(self::FAILED, error: $e->getMessage());
        }
        $output = (string) ob_get_clean();
        $_SERVER = $server;

        // The real Authorize redirects to its forbidden page and, with exit disabled, lets the chain go on
        return str_contains($output, 'authorize/error/forbidden') ? new self(self::DENIED) : $outcome;
    }


    /**
     * The IdP's Responder: the chain is done and the attributes are what the SP is sent.
     *
     * @param array<string, mixed> $state
     */
    public static function responded(array $state): void
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $state['Attributes'];
        /** @var array<mixed> $sp */
        $sp = $state['SPMetadata'];

        // SimpleSAMLphp's own NameID selection, a private method of the SAML 2 IdP, on the state the chain left
        $spMetadata = Configuration::loadFromArray($sp);
        $selection = new ReflectionMethod(SAML2::class, 'generateNameId');
        /** @var \SAML2\XML\saml\NameID $nameId */
        $nameId = $selection->invoke(null, IdP::getByState($state)->getConfig(), $spMetadata, $state);

        throw new LoginEnded(new self(self::RELEASED, $attributes, '', $nameId->getFormat(), $nameId->getValue()));
    }


    /**
     * @param array<string, mixed> $state
     */
    public static function failed(SspException $exception, array $state): void
    {
        $cause = $exception->getPrevious() ?? $exception;

        throw new LoginEnded(new self(self::FAILED, error: $cause->getMessage()));
    }
}
