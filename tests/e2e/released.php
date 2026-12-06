<?php

/**
 * Helper of tests/e2e/sandbox.sh.
 * php released.php html: stdin is the simulator page; prints its released attributes as sorted "name=value" lines
 * php released.php saml: stdin is a base64 SAMLResponse; prints its attribute statement the same way
 * php released.php denied: stdin is the simulator page; prints "denied" when the simulation denies access
 * php released.php nameid-html: stdin is the simulator page; prints its NameID as "format<TAB>value" (* if random)
 * php released.php nameid-saml: stdin is a base64 SAMLResponse; prints its NameID the same way
 * php released.php sps: the entity IDs of the demo SPs (sandbox/metadata)
 * php released.php users: the names of the demo users (sandbox/release-cases)
 * php released.php fields <user>: the simulator form fields of a demo user, as NUL-separated curl arguments
 * php released.php request <entityId> <destination>: the HTTP-Redirect SAMLRequest value of a plain AuthnRequest
 */

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__, 2);
$mode = $argv[1] ?? '';

if ($mode === 'sps') {
    $metadata = [];
    require $root . '/sandbox/metadata/saml20-sp-remote.php';
    echo implode("\n", array_keys($metadata)), "\n";
    exit(0);
}

if ($mode === 'users' || $mode === 'fields') {
    require $root . '/vendor/autoload.php';
    $parsed = Yaml::parseFile($root . '/sandbox/release-cases/demo.yaml');
    $users = is_array($parsed) && is_array($parsed['users'] ?? null) ? $parsed['users'] : [];
    if ($mode === 'users') {
        echo implode("\n", array_keys($users)), "\n";
        exit(0);
    }
    $user = $users[$argv[2] ?? ''] ?? [];
    $index = 0;
    foreach (is_array($user) ? $user : [] as $name => $values) {
        $values = array_map(strval(...), array_filter((array) $values, is_scalar(...)));
        echo "--data-urlencode\0attributes[$index][name]=$name\0";
        echo "--data-urlencode\0attributes[$index][values]=", implode("\n", $values), "\0";
        ++$index;
    }
    exit(0);
}

if ($mode === 'request') {
    $xml = '<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"'
        . ' xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_' . bin2hex(random_bytes(16)) . '" Version="2.0"'
        . ' IssueInstant="' . gmdate('Y-m-d\TH:i:s\Z') . '" Destination="' . htmlspecialchars($argv[3]) . '">'
        . '<saml:Issuer>' . htmlspecialchars($argv[2]) . '</saml:Issuer></samlp:AuthnRequest>';
    echo rawurlencode(base64_encode((string) gzdeflate($xml)));
    exit(0);
}

$input = (string) stream_get_contents(STDIN);
$lines = [];
$document = new DOMDocument();

if ($mode === 'nameid-html') {
    @$document->loadHTML($input);
    foreach ($document->getElementsByTagName('dl') as $dl) {
        if (!$dl->hasAttribute('data-urt-nameid')) {
            continue;
        }
        $format = $dl->getAttribute('data-urt-nameid');
        $classes = [];
        foreach ($dl->getElementsByTagName('*') as $element) {
            array_push($classes, ...explode(' ', $element->getAttribute('class')));
        }
        // A transient NameID no filter set is random, and the page no longer marks it
        $transient = $format === 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';
        $random = in_array('urt-example', $classes, true) || ($transient && !in_array('urt-by', $classes, true));
        $value = $dl->getElementsByTagName('code')->item(0)->textContent ?? '';
        echo $format, "\t", $random ? '*' : $value, "\n";
        break;
    }
    exit(0);
}

if ($mode === 'nameid-saml') {
    $document->loadXML((string) base64_decode(trim($input), true));
    foreach ($document->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'NameID') as $nameId) {
        echo $nameId->getAttribute('Format'), "\t", $nameId->textContent, "\n";
        break;
    }
    exit(0);
}

if ($mode === 'denied') {
    echo str_contains($input, 'data-urt-result="denied"') ? "denied\n" : '';
    exit(0);
}

if ($mode === 'saml') {
    $document->loadXML((string) base64_decode(trim($input), true));
    foreach ($document->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Attribute') as $attribute) {
        foreach ($attribute->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'AttributeValue') as $v) {
            $lines[] = $attribute->getAttribute('Name') . '=' . $v->textContent;
        }
    }
} else {
    @$document->loadHTML($input);
    foreach ($document->getElementsByTagName('li') as $row) {
        $classes = explode(' ', $row->getAttribute('class'));
        $sent = in_array('urt-diff', $classes, true) && !in_array('urt-diff--del', $classes, true);
        if (!$row->hasAttribute('data-attribute') || !$sent) {
            continue;
        }
        foreach ($row->getElementsByTagName('code') as $value) {
            if (!in_array('urt-val--old', explode(' ', $value->getAttribute('class')), true)) {
                $lines[] = $row->getAttribute('data-attribute') . '=' . $value->textContent;
            }
        }
    }
}

sort($lines);
echo implode("\n", $lines), "\n";
