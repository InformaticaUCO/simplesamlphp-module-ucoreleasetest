<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest;

use RuntimeException;
use SimpleSAML\Session;
use SimpleSAML\Utils;

use function hash_equals;
use function hash_hmac;
use function is_string;

/**
 * A form token bound to the session: an HMAC of the session ID, so nothing is stored to check it.
 */
final readonly class CsrfToken
{
    public function __construct(
        private string $secret,
        private string $sessionId,
    ) {
    }


    public static function forCurrentSession(): self
    {
        $sessionId = Session::getSessionFromRequest()->getSessionId();
        if ($sessionId === null) {
            throw new RuntimeException('A form token needs a session, and this one is transient.');
        }

        return new self((new Utils\Config())->getSecretSalt(), $sessionId);
    }


    public function value(): string
    {
        return hash_hmac('sha256', 'ucoreleasetest-form|' . $this->sessionId, $this->secret);
    }


    public function isValid(mixed $token): bool
    {
        return is_string($token) && hash_equals($this->value(), $token);
    }
}
