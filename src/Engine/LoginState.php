<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\Engine;

use SAML2\Constants;
use SimpleSAML\Auth\ProcessingChain;
use SimpleSAML\Auth\State;
use SimpleSAML\Configuration;
use Throwable;

use function is_array;
use function is_string;
use function microtime;

/**
 * The state the chain runs on, as SimpleSAMLphp's SAML2 IdP (SAML2::receiveAuthnRequest) and IdP
 * (handleAuthenticationRequest, postAuth) build it before the chain, for a plain AuthnRequest: no NameIDPolicy,
 * no Scoping but the RequesterIDs given (no IDPList, no ProxyCount), no ForceAuthn, no IsPassive and no ACS chosen
 * by the request.
 */
final class LoginState
{
    /**
     * Keys the IdP sets before the chain that the engine leaves out, with the reason.
     */
    public const array LEFT_OUT = [
        'saml:RequestId' => 'The ID of the AuthnRequest, random per request. Only the response reads it.',
        'saml:RelayState' => 'Chosen by the SP for each request. Only the response reads it.',
        'core:username' => 'Only set when the request carries a login hint, which a plain request does not.',
        'Responder' => 'The callback that sends the response, after the chain.',
        State::EXCEPTION_HANDLER_FUNC => 'The callback that sends an error response.',
        State::RESTART => 'The URL that restarts a lost login.',
        'ReturnCallback' => 'The callback the authsource returns to; the engine starts after the login.',
        '\SimpleSAML\Auth\Source.*' => 'The authsource\'s bookkeeping of the login in progress.',
        'Authority, Expire, AuthnInstant, RememberMe, saml:sp:*, saml:AuthenticatingAuthority' =>
            'Set by the authsource and the session, not by the IdP: they depend on how the user logged in.',
        'PreviousSSOTimestamp' => 'Only on a second login to the same SP in a session; a simulation is a first login.',
    ];


    /**
     * @param array<mixed> $idpMetadata The hosted IdP's metadata, as the metadata handler returns it
     * @param array<mixed> $spMetadata The SP's metadata, as the metadata handler returns it
     * @param array<string, mixed> $attributes
     * @param callable $returnCall Required by ProcessingChain, never called: the chain is never resumed
     * @param list<string> $requesterIds The request's Scoping RequesterIDs
     * @return array<string, mixed>
     */
    public static function build(
        string $idpEntityId,
        array $idpMetadata,
        array $spMetadata,
        array $attributes,
        callable $returnCall,
        array $requesterIds = [],
    ): array {
        $idp = Configuration::loadFromArray($idpMetadata);
        $sp = Configuration::loadFromArray($spMetadata);
        try {
            $acs = $sp->getDefaultEndpoint('AssertionConsumerService', self::responseBindings($idp), null);
        } catch (Throwable) {
            // Endpoints written as SimpleSAMLphp 1.x strings: no filter reads them, the rest can still be simulated
            $acs = null;
        }

        return [
            // SAML2::receiveAuthnRequest
            'SPMetadata' => $spMetadata,
            'saml:IDPList' => $sp->getOptionalArrayizeString('IDPList', []),
            'saml:ProxyCount' => $sp->getOptionalInteger('ProxyCount', null),
            'saml:RequesterID' => $requesterIds,
            'ForceAuthn' => $sp->getOptionalBoolean('ForceAuthn', false),
            'isPassive' => false,
            'saml:ConsumerURL' => is_array($acs) ? $acs['Location'] ?? null : null,
            'saml:Binding' => is_array($acs) ? $acs['Binding'] ?? null : null,
            'saml:NameIDFormat' => null,
            'saml:AllowCreate' => false,
            'saml:Extensions' => [],
            'saml:AuthnRequestReceivedAt' => microtime(true),
            'saml:RequestedAuthnContext' => null,

            // IdP::handleAuthenticationRequest
            'core:IdP' => 'saml2:' . $idpEntityId,
            'core:SP' => self::spEntityId($spMetadata),
            'IdPMetadata' => $idpMetadata,

            // IdP::postAuth
            'Attributes' => $attributes,
            'ReturnCall' => $returnCall,
            'Destination' => $spMetadata,
            'Source' => $idpMetadata,
            ProcessingChain::FILTERS_INDEX => [],
        ];
    }


    /**
     * @return list<string> The bindings SAML2::receiveAuthnRequest accepts for the response
     */
    private static function responseBindings(Configuration $idp): array
    {
        $bindings = [Constants::BINDING_HTTP_POST];
        if ($idp->getOptionalBoolean('saml20.sendartifact', false)) {
            $bindings[] = Constants::BINDING_HTTP_ARTIFACT;
        }
        if ($idp->getOptionalBoolean('saml20.hok.assertion', false)) {
            $bindings[] = Constants::BINDING_HOK_SSO;
        }
        if ($idp->getOptionalBoolean('saml20.ecp', false)) {
            $bindings[] = Constants::BINDING_PAOS;
        }

        return $bindings;
    }


    /**
     * @param array<mixed> $spMetadata
     */
    private static function spEntityId(array $spMetadata): ?string
    {
        foreach (['entityid', 'entityID'] as $key) {
            if (is_string($spMetadata[$key] ?? null)) {
                return $spMetadata[$key];
            }
        }

        return null;
    }
}
