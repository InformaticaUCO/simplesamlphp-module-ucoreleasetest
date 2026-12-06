<?php

$metadata['https://sp-one.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-one.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-one.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        70 => ['class' => 'core:AttributeLimit', 'uid', 'mail', 'urn:oasis:names:tc:SAML:attribute:subject-id'],
    ],
];

$metadata['https://sp-two.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-two.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-two.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    'authproc' => [
        80 => ['class' => 'core:AttributeAdd', 'chainOrder' => ['sp']],
        95 => [
            'class' => 'core:AttributeAdd',
            '%precondition' => 'return in_array("staff", $attributes["eduPersonAffiliation"] ?? [], true);',
            'staffOnly' => ['yes'],
        ],
    ],
];

// Two filters that fail to load and one that is fine: all load errors are reported
$metadata['https://sp-broken-load.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-broken-load.example.org/sp/acs',
    'authproc' => [
        71 => ['class' => 'core:AttributeConditionalAdd', 'noSuchOption' => ['x']],
        72 => ['class' => 'core:AttributeAdd', 'ok' => ['yes']],
        73 => ['class' => 'nomodule:NoSuchFilter'],
    ],
];

$metadata['https://sp-parse-error.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-parse-error.example.org/sp/acs',
    'authproc' => [
        71 => ['class' => 'core:AttributeAdd', 'before' => ['yes']],
        72 => ['class' => 'core:AttributeAdd', '%precondition' => 'return (;', 'x' => ['y']],
    ],
];

$metadata['https://sp-precondition-throws.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-precondition-throws.example.org/sp/acs',
    'authproc' => [
        72 => ['class' => 'core:AttributeAdd', '%precondition' => 'throw new \RuntimeException("boom");', 'x' => ['y']],
    ],
];

$metadata['https://sp-throws.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-throws.example.org/sp/acs',
    'authproc' => [
        71 => ['class' => 'core:AttributeAdd', 'before' => ['yes']],
        72 => ['class' => \SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter::class],
        73 => ['class' => 'core:AttributeAdd', 'after' => ['yes']],
    ],
];
