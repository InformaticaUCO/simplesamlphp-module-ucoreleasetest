<?php

/**
 * Prints the attributes in stdin as sorted "name=value" lines, to compare a simulation with a real login.
 * php released.php html: the simulator page's released attributes
 * php released.php saml: a base64 SAMLResponse's attribute statement
 */

declare(strict_types=1);

$input = (string) stream_get_contents(STDIN);
$lines = [];
$document = new DOMDocument();

if (($argv[1] ?? '') === 'saml') {
    $document->loadXML((string) base64_decode(trim($input), true));
    foreach ($document->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Attribute') as $attribute) {
        foreach ($attribute->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'AttributeValue') as $v) {
            $lines[] = $attribute->getAttribute('Name') . '=' . $v->textContent;
        }
    }
} else {
    @$document->loadHTML($input);
    foreach ($document->getElementsByTagName('tr') as $row) {
        if (!$row->hasAttribute('data-attribute')) {
            continue;
        }
        foreach ($row->getElementsByTagName('li') as $value) {
            if ($value->hasAttribute('data-value')) {
                $lines[] = $row->getAttribute('data-attribute') . '=' . $value->getAttribute('data-value');
            }
        }
    }
}

sort($lines);
echo implode("\n", $lines), "\n";
