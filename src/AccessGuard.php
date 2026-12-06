<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use SimpleSAML\Configuration;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The module's optional IP restriction. Every controller of the module calls it before anything else.
 */
final class AccessGuard
{
    private Configuration $moduleConfig;


    public function __construct(?Configuration $moduleConfig = null)
    {
        $this->moduleConfig = $moduleConfig ?? ModuleConfig::load();
    }


    /**
     * A 403 when 'allowed.ips' is set and the client is outside it, null when the request may go on. The client
     * IP is Request::getClientIp(), so forwarded headers count only from the trusted proxies of the installation.
     */
    public function check(Request $request): ?Response
    {
        $ranges = $this->moduleConfig->getOptionalArray('allowed.ips', []);
        if ($ranges === []) {
            return null;
        }

        $ip = $request->getClientIp();
        if ($ip !== null && IpUtils::checkIP($ip, array_map(strval(...), $ranges))) {
            return null;
        }

        return new Response('Forbidden', Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain']);
    }
}
