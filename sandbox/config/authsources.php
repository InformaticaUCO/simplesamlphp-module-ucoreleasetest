<?php

// Runs after the sandbox's: every user of the release cases can log in, with the password "<name>pass".
// tests/e2e/sandbox.sh compares each of them with the simulator.
$demo = \Symfony\Component\Yaml\Yaml::parseFile('/app/sandbox/release-cases/demo.yaml');
foreach ($demo['users'] as $name => $attributes) {
    $config['example-userpass']['users']["$name:{$name}pass"] = $attributes;
}
