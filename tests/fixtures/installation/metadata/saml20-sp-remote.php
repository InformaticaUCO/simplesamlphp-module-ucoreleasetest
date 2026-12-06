<?php

$metadata['https://sp-one.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-one.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-one.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
    'authproc' => [
        70 => ['class' => 'core:AttributeLimit', 'uid', 'mail'],
    ],
];

$metadata['https://sp-two.example.org/sp'] = [
    'AssertionConsumerService' => 'https://sp-two.example.org/sp/acs',
    'SingleLogoutService' => 'https://sp-two.example.org/sp/slo',
    'NameIDFormat' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
];
