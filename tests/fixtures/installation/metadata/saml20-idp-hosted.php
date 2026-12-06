<?php

$metadata['https://idp.example.org/saml2/idp/metadata.php'] = [
    'host' => '__DEFAULT__',
    'auth' => 'fixture-auth',
    'privatekey' => 'fixture.key',
    'certificate' => 'fixture.crt',

    // Filters that apply to every SP of this IdP
    'authproc' => [
        60 => ['class' => 'core:AttributeAdd', 'schacHomeOrganization' => ['example.org']],
    ],
];
