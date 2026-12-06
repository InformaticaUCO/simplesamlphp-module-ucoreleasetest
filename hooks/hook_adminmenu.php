<?php

declare(strict_types=1);

use SimpleSAML\Locale\Translate;
use SimpleSAML\Module;
use SimpleSAML\XHTML\Template;

/**
 * Adds the rules view to SimpleSAMLphp's admin menu.
 */
function ucoreleasetest_hook_adminmenu(Template &$template): void
{
    $template->getLocalization()->addModuleDomain('ucoreleasetest');
    $template->data['menu']['ucoreleasetest'] = [
        'url' => Module::getModuleURL('ucoreleasetest/rules'),
        'name' => Translate::noop('Authproc rules'),
    ];
}
