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

$metadata['https://sp-three.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-three.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-three.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        55 => [
            'class' => 'core:AttributeAlter',
            'subject' => 'mail',
            'pattern' => '/@example\.org$/',
            'replacement' => '@alumni.example.org',
        ],
        82 => [
            'class' => 'core:AttributeAlter',
            'subject' => 'chainOrder',
            'pattern' => '/^config$/',
            'replacement' => 'config-altered',
        ],
        85 => [
            'class' => 'core:AttributeAlter',
            'subject' => 'uid',
            'pattern' => '/^nomatch$/',
            'replacement' => 'x',
        ],
        86 => [
            'class' => 'core:AttributeAdd',
            '%precondition' => 'return isset($attributes["uid"]);',
            'tag' => ['t'],
        ],
        87 => [
            'class' => 'core:AttributeAdd',
            '%precondition' => 'return isset($attributes["nothing"]);',
            'never' => ['t'],
        ],
        99 => ['class' => 'core:AttributeLimit', 'uid', 'mail', 'chainOrder', 'tag'],
    ],
];

$metadata['https://sp-four.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-four.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-four.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        61 => ['class' => 'core:AttributeAdd', '%name' => 'Mark as reviewed', 'reviewed' => ['yes']],
    ],
];
