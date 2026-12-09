<?php

$post = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST';
$redirect = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect';

$metadata['https://sp-one.example.org/sp'] = [
    'name' => ['en' => 'Library portal', 'es' => 'Portal de biblioteca'],
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-one.example.org/sp/acs']],
    'SingleLogoutService' => [['Binding' => $redirect, 'Location' => 'https://sp-one.example.org/sp/slo']],
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        70 => ['class' => 'core:AttributeLimit', 'uid', 'mail', 'urn:oasis:names:tc:SAML:attribute:subject-id'],
    ],
];

$metadata['https://sp-two.example.org/sp'] = [
    'UIInfo' => ['DisplayName' => ['en' => 'Staff intranet']],
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-two.example.org/sp/acs']],
    'SingleLogoutService' => [['Binding' => $redirect, 'Location' => 'https://sp-two.example.org/sp/slo']],
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    'attributes.NameFormat' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:basic',
    'attributeencodings' => ['uid' => 'base64'],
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
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-broken-load.example.org/sp/acs']],
    'authproc' => [
        71 => ['class' => 'core:AttributeConditionalAdd', 'noSuchOption' => ['x']],
        72 => ['class' => 'core:AttributeAdd', 'ok' => ['yes']],
        73 => ['class' => 'nomodule:NoSuchFilter'],
    ],
];

$metadata['https://sp-parse-error.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-parse-error.example.org/sp/acs']],
    'authproc' => [
        71 => ['class' => 'core:AttributeAdd', 'before' => ['yes']],
        72 => ['class' => 'core:AttributeAdd', '%precondition' => 'return (;', 'x' => ['y']],
    ],
];

$metadata['https://sp-precondition-throws.example.org/sp'] = [
    'AssertionConsumerService' => [
        ['Binding' => $post, 'Location' => 'https://sp-precondition-throws.example.org/sp/acs'],
    ],
    'authproc' => [
        72 => ['class' => 'core:AttributeAdd', '%precondition' => 'throw new \RuntimeException("boom");', 'x' => ['y']],
    ],
];

$metadata['https://sp-throws.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-throws.example.org/sp/acs']],
    'authproc' => [
        71 => ['class' => 'core:AttributeAdd', 'before' => ['yes']],
        72 => ['class' => \SimpleSAML\Test\Module\ucoreleasetest\Fixtures\ThrowingFilter::class],
        73 => ['class' => 'core:AttributeAdd', 'after' => ['yes']],
    ],
];

$metadata['https://sp-three.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-three.example.org/sp/acs']],
    'SingleLogoutService' => [['Binding' => $redirect, 'Location' => 'https://sp-three.example.org/sp/slo']],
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

// Interactive and side-effect filters, which a simulation must leave out
$metadata['https://sp-four.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-four.example.org/sp/acs']],
    'authproc' => [
        85 => ['class' => 'consent:Consent', 'store' => 'consent:Cookie'],
        87 => ['class' => 'core:Log', 'level' => 'info'],
        88 => ['class' => 'core:AttributeAdd', 'marker' => ['added']],
        89 => ['class' => 'core:AttributeCopy', 'uid' => 'copiedUid'],
    ],
];

// Filters referenced with ::class, which the skip list knows as module:Name
$metadata['https://sp-class-ref.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-class-ref.example.org/sp/acs']],
    'authproc' => [
        50 => ['class' => \SimpleSAML\Module\core\Auth\Process\AttributeCopy::class, 'uid' => 'copiedUid'],
        55 => ['class' => \SimpleSAML\Module\core\Auth\Process\AttributeDump::class],
    ],
];

$metadata['https://sp-five.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-five.example.org/sp/acs']],
    'SingleLogoutService' => [['Binding' => $redirect, 'Location' => 'https://sp-five.example.org/sp/slo']],
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        61 => ['class' => 'core:AttributeAdd', '%name' => 'Mark as reviewed', 'reviewed' => ['yes']],
    ],
];

// Configuration the rules view must mask or escape
$metadata['https://sp-secret.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-secret.example.org/sp/acs']],
    'authproc' => [
        40 => [
            'class' => 'ldap:AttributeAddFromLDAP',
            'ldap.hostname' => 'ldap.example.org',
            'ldap.password' => 'fixture-bind-password',
        ],
        41 => ['class' => 'core:AttributeAdd', 'note' => ['<b>not markup</b>']],
        42 => ['class' => 'core:PHP', 'code' => "\$attributes['x'] = ['<i>y</i>'];\n"],
        43 => ['class' => 'core:AttributeAdd', 'apiToken' => ['fixture-api-token']],
    ],
];

// Only staff and faculty get in; the filter after it runs only for them
$metadata['https://sp-authorize.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-authorize.example.org/sp/acs']],
    'authproc' => [
        70 => ['class' => 'authorize:Authorize', 'eduPersonAffiliation' => ['/^staff$/', '/^faculty$/']],
        75 => ['class' => 'core:AttributeAdd', 'afterAuthorize' => ['yes']],
    ],
];

// Alumni are kept out, and banned users of this SP
$metadata['https://sp-authorize-deny.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-authorize-deny.example.org/sp/acs']],
    'authproc' => [
        70 => [
            'class' => 'authorize:Authorize',
            'deny' => true,
            'regex' => false,
            'eduPersonAffiliation' => ['alum'],
            'eduPersonEntitlement' => ['banned', 'spEntityIDs' => ['https://sp-authorize-deny.example.org/sp']],
        ],
    ],
];

// The AttributeLimit has no list: it takes the SP's attributes metadata
$metadata['https://sp-metadata-limit.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-metadata-limit.example.org/sp/acs']],
    'attributes' => ['uid', 'eduPersonAffiliation' => ['student']],
    'authproc' => [
        80 => ['class' => 'core:AttributeLimit'],
    ],
];

// Identifiers that filters build from the state: the SP, the IdP and their metadata
$metadata['https://sp-identifiers.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-identifiers.example.org/sp/acs']],
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    'authproc' => [
        70 => [
            'class' => 'saml:PairwiseID',
            'identifyingAttribute' => 'uid',
            'scopeAttribute' => 'schacHomeOrganization',
        ],
        71 => ['class' => 'core:TargetedID', 'identifyingAttribute' => 'uid'],
        72 => [
            'class' => 'saml:PersistentNameID',
            'identifyingAttribute' => 'uid',
            'NameQualifier' => true,
            'SPNameQualifier' => true,
        ],
        73 => ['class' => 'saml:PersistentNameID2TargetedID', 'attribute' => 'persistentTargetedID'],
    ],
];

// A filter whose value differs on every login
$metadata['https://sp-random.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-random.example.org/sp/acs']],
    'authproc' => [
        70 => ['class' => \SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RandomLoginToken::class],
        71 => ['class' => 'core:AttributeAdd', 'fixed' => ['same-every-login']],
        72 => ['class' => 'saml:TransientNameID'],
    ],
];

// The random value, renamed, altered and copied by reproducible filters after it
$randomThen = static fn (string $sp, array $filter): array => [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => "https://$sp.example.org/sp/acs"]],
    'authproc' => [
        70 => ['class' => \SimpleSAML\Test\Module\ucoreleasetest\Fixtures\RandomLoginToken::class],
        71 => $filter,
    ],
];
$metadata['https://sp-random-map.example.org/sp'] = $randomThen(
    'sp-random-map',
    ['class' => 'core:AttributeMap', 'loginToken' => 'token'],
);
$metadata['https://sp-random-alter.example.org/sp'] = $randomThen(
    'sp-random-alter',
    ['class' => 'core:AttributeAlter', 'subject' => 'loginToken', 'pattern' => '/^/', 'replacement' => 'x-'],
);
$metadata['https://sp-random-copy.example.org/sp'] = $randomThen(
    'sp-random-copy',
    ['class' => 'core:AttributeCopy', 'loginToken' => 'tokenCopy'],
);
$metadata['https://sp-random-nameid.example.org/sp'] = [
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
    ...$randomThen(
        'sp-random-nameid',
        [
            'class' => 'saml:AttributeNameID',
            'identifyingAttribute' => 'loginToken',
            'Format' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
        ],
    ),
];
$metadata['https://sp-random-map-many.example.org/sp'] = $randomThen(
    'sp-random-map-many',
    ['class' => 'core:AttributeMap', 'loginToken' => 'token', 'mail' => 'email'],
);
$metadata['https://sp-random-php.example.org/sp'] = $randomThen(
    'sp-random-php',
    [
        'class' => 'core:PHP',
        'code' => '$attributes["greeting"] = ["hi " . ($attributes["givenName"][0] ?? "")]; unset($attributes["loginToken"]);',
    ],
);

// A hub that releases more to one requester it proxies
$metadata['https://sp-requester.example.org/sp'] = [
    'AssertionConsumerService' => [['Binding' => $post, 'Location' => 'https://sp-requester.example.org/sp/acs']],
    'authproc' => [
        70 => [
            'class' => 'core:AttributeAdd',
            '%precondition' =>
                'return in_array("https://proxied.example.edu/sp", $state["saml:RequesterID"], true);',
            'proxied' => ['yes'],
        ],
    ],
];
