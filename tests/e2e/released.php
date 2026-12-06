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
