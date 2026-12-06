<?php

// A made-up SimpleSAMLphp installation for the tests. No real data.
$config = [
    'baseurlpath' => 'https://idp.example.org/simplesaml/',
    'secretsalt' => 'fixture-salt-not-a-secret',
    'technicalcontact_email' => 'admin@example.org',
    'technicalcontact_name' => 'Fixture admin',
    'timezone' => 'UTC',
    'logging.handler' => 'errorlog',
    'enable.saml20-idp' => true,

    'store.type' => 'phpsession',

    'module.enable' => [
        'admin' => true,
        'authorize' => true,
        'core' => true,
        'saml' => true,
        'ucoreleasetest' => true,
    ],
    'language.available' => ['en', 'es'],

    'metadata.sources' => [
        ['type' => 'flatfile', 'directory' => __DIR__ . '/../metadata'],
    ],

    // Filters that apply to every SP
    'authproc.idp' => [
        50 => ['class' => 'core:AttributeAdd', 'eduPersonAffiliation' => ['member']],
        80 => ['class' => 'core:AttributeAdd', 'chainOrder' => ['config']],
        90 => ['class' => \SimpleSAML\Test\Module\ucoreleasetest\Fixtures\DisplayNameFromParts::class],
    ],
];
