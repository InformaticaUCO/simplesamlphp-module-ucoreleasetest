<?php

declare(strict_types=1);

namespace SimpleSAML\Test\Module\ucoreleasetest;

use PHPUnit\Framework\TestCase;
use SimpleSAML\Module\ucoreleasetest\CsrfToken;

final class CsrfTokenTest extends TestCase
{
    public function testTheTokenOfTheSessionIsValid(): void
    {
        $token = new CsrfToken('fixture-secret', 'session-a');

        $this->assertTrue($token->isValid($token->value()));
    }


    public function testATokenOfAnotherSessionOrSecretIsNot(): void
    {
        $token = new CsrfToken('fixture-secret', 'session-a');

        $this->assertFalse($token->isValid((new CsrfToken('fixture-secret', 'session-b'))->value()));
        $this->assertFalse($token->isValid((new CsrfToken('other-secret', 'session-a'))->value()));
    }


    public function testAMissingTokenIsNotValid(): void
    {
        $token = new CsrfToken('fixture-secret', 'session-a');

        $this->assertFalse($token->isValid(null));
        $this->assertFalse($token->isValid(''));
        $this->assertFalse($token->isValid(['x']));
    }
}
