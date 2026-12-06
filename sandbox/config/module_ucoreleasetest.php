<?php

require '/app/config-templates/module_ucoreleasetest.php';

$config['names'] = [
    'authproc.idp' => [
        41 => 'Sandbox marker',
        42 => ['core:AttributeAlter', 'Sandbox marker altered'],
    ],
];
