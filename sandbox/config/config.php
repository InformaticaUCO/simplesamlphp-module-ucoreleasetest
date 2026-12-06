<?php

// Runs after the sandbox's config.php: a demo chain for the rules view and the simulator. Made-up data only.
$config['module.enable']['authorize'] = true;

$config['authproc.idp'][10] = [
    'class' => 'core:AttributeAdd',
    'schacHomeOrganization' => ['example.org'],
];
$config['authproc.idp'][20] = [
    'class' => 'core:ScopeAttribute',
    'scopeAttribute' => 'schacHomeOrganization',
    'sourceAttribute' => 'uid',
    'targetAttribute' => 'eduPersonPrincipalName',
];
$config['authproc.idp'][21] = [
    'class' => 'core:ScopeAttribute',
    'scopeAttribute' => 'schacHomeOrganization',
    'sourceAttribute' => 'eduPersonAffiliation',
    'targetAttribute' => 'eduPersonScopedAffiliation',
];
$config['authproc.idp'][30] = [
    'class' => 'saml:SubjectID',
    'identifyingAttribute' => 'uid',
    'scopeAttribute' => 'schacHomeOrganization',
];
$config['authproc.idp'][32] = [
    'class' => 'core:TargetedID',
    'identifyingAttribute' => 'uid',
];
$config['authproc.idp'][35] = ['class' => 'core:AttributeDump'];

// tests/e2e/sandbox.sh checks these two.
$config['authproc.idp'][41] = ['class' => 'core:AttributeAdd', 'sandboxMarker' => ['e2e']];
$config['authproc.idp'][42] = [
    'class' => 'core:AttributeAlter',
    'subject' => 'sandboxMarker',
    'pattern' => '/^e2e$/',
    'replacement' => 'e2e-altered',
];

$config['authproc.idp'][90] = 'core:AttributeLimit';
