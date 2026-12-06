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
