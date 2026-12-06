<?php

/**
 * Configuration template for the ucoreleasetest module.
 *
 * Copy this file to your SimpleSAMLphp config directory as `module_ucoreleasetest.php`.
 */

$config = [
    // Master switch: when false the module does nothing
    'enabled' => true,

    // The rules view, an admin page listing the authproc chain per SP. When false it answers 404.
    'rules.enabled' => true,

    // Release cases (a case file or a directory of them) whose shared `users:` the simulator offers as fixtures.
    // 'cases.path' => '/var/www/idp-config/release-cases',

    // Restricts every page of the module to these IP ranges (IPv4 and IPv6, CIDR or a single address); any
    // other client gets a bare 403. Unset or empty means no restriction. Behind a reverse proxy the client IP
    // is the forwarded one only when the proxy is a trusted proxy of the installation (Symfony's
    // Request::setTrustedProxies()); otherwise it is the proxy's address.
    // 'allowed.ips' => ['10.0.0.0/8', '2001:db8:1::/48'],

    // Filter classes the chain engine does not build or run, because they redirect, end the process
    // or have side effects (logging, statistics, databases, LDAP). Every skipped filter is listed with
    // the reason. The defaults are in the README. 'module:Name' and the ::class spelling of the same
    // filter match each other. An entry is 'class' or 'class' => 'reason'.
    //
    // 'skip' replaces the default list; leave it out to keep the defaults.
    // 'skip' => ['consent:Consent' => 'Redirects to the consent page', 'core:Log'],
    //
    // 'skip.add' adds to the list in force (the defaults, or 'skip' when set).
    // 'skip.add' => ['mymodule:AskSecondFactor' => 'Redirects to the second factor page'],

    // Human names for filters, by origin and priority. The origin is 'authproc.idp' (config.php), the
    // hosted IdP entity ID or an SP entity ID. A value is the name, or [expected class, name]: the engine
    // reports an error when the filter at that priority is of another class. Ignored for filters that
    // have '%name' when the installed SimpleSAMLphp supports it.
    //
    // 'names' => [
    //     'authproc.idp' => [54 => 'Full name from the HR system'],
    //     'https://sp.example.org/sp' => [
    //         60 => ['core:AttributeAlter', 'The SP wants uid as an OID'],
    //     ],
    // ],
    'names' => [],
];
