<?php

// The IdP's authsource, for the tests that log in through the real IdP code. No real users.
$config = [
    'fixture-auth' => [\SimpleSAML\Test\Module\ucoreleasetest\Fixtures\FixtureUserSource::class],
];
