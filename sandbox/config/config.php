<?php

// Runs after the sandbox's config.php. Filters for the rules view e2e test, named in module_ucoreleasetest.php.
$config['authproc.idp'][41] = ['class' => 'core:AttributeAdd', 'sandboxMarker' => ['e2e']];
$config['authproc.idp'][42] = [
    'class' => 'core:AttributeAlter',
    'subject' => 'sandboxMarker',
    'pattern' => '/^e2e$/',
    'replacement' => 'e2e-altered',
];
