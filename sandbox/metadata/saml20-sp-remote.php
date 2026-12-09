<?php

// Runs after the sandbox's saml20-sp-remote.php: demo SPs for the simulator. They have no real endpoints.
$acs = static fn (string $host): array => [[
    'Binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
    'Location' => "https://$host/saml/acs",
]];

$metadata['https://campus.example.org/sp'] = [
    'name' => ['en' => 'Virtual campus', 'es' => 'Campus virtual'],
    'AssertionConsumerService' => $acs('campus.example.org'),
    'attributes' => ['uid', 'mail', 'givenName', 'eduPersonScopedAffiliation'],
    'authproc' => [
        60 => [
            'class' => 'core:AttributeAlter',
            'subject' => 'eduPersonScopedAffiliation',
            'pattern' => '/^student@/',
            'replacement' => 'learner@',
        ],
        // Written on one line, as it often is: the rules view formats it
        65 => [
            'class' => 'core:PHP',
            'code' => '$attributes["mail"] = array_map("strtolower", $attributes["mail"] ?? []); '
                . 'if (empty($attributes["givenName"])) { $attributes["givenName"] = $attributes["uid"]; }',
        ],
    ],
];

$metadata['https://library.example.org/sp'] = [
    'name' => ['en' => 'Library', 'es' => 'Biblioteca'],
    'AssertionConsumerService' => $acs('library.example.org'),
    'attributes' => [
        'eduPersonScopedAffiliation',
        'eduPersonTargetedID',
        'urn:oasis:names:tc:SAML:attribute:pairwise-id',
        'urn:oasis:names:tc:SAML:attribute:subject-id',
    ],
    'authproc' => [
        55 => [
            'class' => 'saml:PairwiseID',
            'identifyingAttribute' => 'uid',
            'scopeAttribute' => 'schacHomeOrganization',
        ],
    ],
];

$metadata['https://intranet.example.org/sp'] = [
    'name' => ['en' => 'Staff intranet', 'es' => 'Intranet de personal'],
    'AssertionConsumerService' => $acs('intranet.example.org'),
    'attributes' => ['uid', 'mail', 'eduPersonPrincipalName', 'department'],
    'authproc' => [
        50 => [
            'class' => 'authorize:Authorize',
            'eduPersonAffiliation' => ['/^employee$/', '/^faculty$/'],
        ],
        70 => [
            'class' => 'core:AttributeAdd',
            'department' => ['IT services'],
        ],
    ],
];

$metadata['https://portal.example.org/sp'] = [
    'name' => ['en' => 'Student portal', 'es' => 'Portal del estudiante'],
    'AssertionConsumerService' => $acs('portal.example.org'),
    'attributes' => ['uid', 'mail'],
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    'authproc' => [
        56 => [
            'class' => 'saml:PersistentNameID',
            'identifyingAttribute' => 'uid',
        ],
    ],
];
