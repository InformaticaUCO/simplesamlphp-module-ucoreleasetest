<?php

$metadata['https://idp.example.org/saml2/idp/metadata.php'] = [
    'host' => '__DEFAULT__',
    'auth' => 'fixture-auth',
    'privatekey' => 'fixture.key',
    'certificate' => 'fixture.crt',

    'attributeencodings' => ['sn' => 'base64'],

    // Filters that apply to every SP of this IdP
    'authproc' => [
        60 => ['class' => 'core:AttributeAdd', 'schacHomeOrganization' => ['example.org']],
        65 => [
            'class' => 'saml:SubjectID',
            'identifyingAttribute' => 'uid',
            'scopeAttribute' => 'schacHomeOrganization',
        ],
        80 => ['class' => 'core:AttributeAdd', 'chainOrder' => ['idp']],
    ],
];
