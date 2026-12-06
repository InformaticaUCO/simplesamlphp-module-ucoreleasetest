# SimpleSAMLphp Release Test Module (`ucoreleasetest`)

A SimpleSAMLphp 2.5+ module to know which attributes an Identity Provider releases to a Service Provider without a
login. It builds the IdP's `authproc` chain (`authproc.idp` in `config.php`, `authproc` in the hosted IdP metadata and
in the SP's metadata), runs it filter by filter on made-up user attributes and reports the result.

The module is under construction: it has the chain engine and release cases for PHPUnit, with no CLI or pages yet.

```php
$engine = new \SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine(
    \SimpleSAML\Configuration::getInstance(),
    \SimpleSAML\Metadata\MetaDataStorageHandler::getMetadataHandler(),
);
$result = $engine->run('https://sp.example.org/sp', ['uid' => ['student01']]);
$result->attributes; // what the SP receives
$result->filters;    // origin, priority and class of each filter, in run order
```

## Filter names

Every filter of the result has a name and the source of that name (`$filter->name`, `$filter->nameSource`).
There are three sources, tried in this order:

1. `%name` in the filter's own configuration, when the installed SimpleSAMLphp supports it. Support is detected with
   `method_exists(ProcessingFilter::class, 'getFilterName')`, not by version, so a patched SimpleSAMLphp works.
2. The `names` map of `module_ucoreleasetest.php`, by origin and priority. A value is a name, or
   `[expected class, name]` to detect that the filter at that priority changed and the name went stale.
3. None: the filter is unnamed and `$filter->label()` gives its class plus priority.

Name mistakes are errors in `$result->errors`, not exceptions:

- `%name` on a filter when SimpleSAMLphp does not support it. Filters such as `core:AttributeAdd` treat unknown keys
  as attributes, so the name would be released to the SP.
- A configured name with no filter at that origin and priority.
- A configured class that does not match the filter's.

Two filters at the same priority in one PHP array replace each other before the module sees them, so the engine
cannot detect it.

## Skipped filters

Filters that redirect, end the process or touch real systems are removed before they are built, so a simulation
never prints HTML, calls `exit` or queries a database. They are listed in `$result->skipped` with the reason.
By default:

| Class | Why |
| --- | --- |
| `consent:Consent`, `preprodwarning:Warning`, `privacyidea:PrivacyideaAuthProc` | Interactive: they redirect |
| `core:AttributeDump`, `core:Log`, `statistics:StatisticsWithAttributes` | They write logs or statistics |
| `ldap:AttributeAddFromLDAP`, `ldap:AttributeAddUsersGroups`, `saml:SQLPersistentNameID`, `sqlattribs:SQLAttributes` | They query an external system |

Skipped filters stay in `$result->trace` at their position, with status `Skipped` and the reason. A filter that throws
is in the trace as `Failed`, with the attributes it received, and is the last entry.

Classes are matched by the class SimpleSAMLphp loads, so `'core:AttributeAdd'` and
`\SimpleSAML\Module\core\Auth\Process\AttributeAdd::class` are the same filter, here and in the `names` map. In
`module_ucoreleasetest.php`, `skip.add` adds classes to the list and `skip` replaces it. An entry is `'class'` or
`'class' => 'reason'`:

```php
'skip.add' => ['mymodule:AskSecondFactor' => 'Redirects to the second factor page'],
```

## Release cases

A release case says "this SP, with these user attributes, receives exactly these attributes". Cases live in YAML
files in the installation's repository, several per file:

```yaml
cases:
  student gets uid and mail:
    sp: https://sp.example.org/sp
    attributes:
      uid: [student01]
      mail: [student01@example.org]
      givenName: [Ana]
    expected:
      uid: [student01]
      mail: [student01@example.org]
```

### Case keys

```yaml
users:                      # shared user fixtures, by key
  student:
    uid: [student01]
    mail: [student01@example.org]

cases:
  student does not get the id:
    description: Students must not receive eduPersonTargetedID   # shown when the case fails
    sp: https://sp.example.org/sp
    user: student           # a key of `users`; or `attributes:` with the values inline
    expected:
      uid: [student01]
    absent: [eduPersonTargetedID]
    mode: subset
    ordered: false
```

| Key | Required | Meaning |
| --- | --- | --- |
| `sp` | yes | The SP's entity ID |
| `user` | one of `user` and `attributes` | Key of a fixture in the file's `users` |
| `attributes` | one of `user` and `attributes` | The user's attributes, attribute name to a list of values |
| `expected` | no | The attributes the SP receives, in the same shape. Default: none |
| `absent` | no | Attributes the SP must not receive. The case fails if any is released, in either mode |
| `mode` | no | `exact` (default): the SP receives the `expected` attributes and no others. `subset`: only the `expected` and `absent` attributes are checked |
| `ordered` | no | `true`: the values of an attribute must come in the listed order. Default `false`: order is ignored |
| `description` | no | What the case checks. Shown first in the failure output |

`users` is per file: a case refers to the fixtures of its own file.

Case files are validated against [`schema/release-cases.schema.json`](schema/release-cases.schema.json), which also
works in editors. An unknown key, a wrong type, a wrong `mode` or an unknown `user` fails with the file, the case and
the path of the error (`typo.yaml: case 'student' at /cases/student: ...`), so a typo is never a silent pass.

A failing case lists what is missing, extra or different. A filter that fails to load or run, or a filter name error,
fails the case too.

Use only made-up users in case files: they are committed to the repository.

To run the cases with PHPUnit, extend `ReleaseCaseTestCase` and say where the installation and the cases are:

```php
<?php

declare(strict_types=1);

namespace App\Tests;

use SimpleSAML\Module\ucoreleasetest\PHPUnit\ReleaseCaseTestCase;

final class ReleaseCasesTest extends ReleaseCaseTestCase
{
    protected static function configDirectory(): string
    {
        return __DIR__ . '/../config';
    }

    protected static function metadataDirectory(): string
    {
        return __DIR__ . '/../metadata';
    }

    protected static function casesPath(): string
    {
        return __DIR__ . '/release-cases'; // a file, or a directory searched for .yaml and .yml files
    }
}
```

Each case is one test, named after its file, SP and case. A failure shows the differences:

```
students.yaml > https://sp.example.org/sp > student gets uid and mail
  missing:   mail: ["student01@example.org"]
  extra:     eduPersonAffiliation: ["member"]
  different: uid: expected ["student01"], released ["student02"]
```

The metadata is read from the flat files in the metadata directory, whatever `metadata.sources` in `config.php` says.
SimpleSAMLphp keeps its configuration in static state: each case loads the installation again and the state is cleared
after it.

## Requirements

- PHP `^8.3`
- SimpleSAMLphp `^2.5`

## Installation

```bash
composer require informaticauco/simplesamlphp-module-ucoreleasetest
```

Copy the configuration template to your SimpleSAMLphp `config/` directory:

```bash
cp vendor/simplesamlphp/simplesamlphp/modules/ucoreleasetest/config-templates/module_ucoreleasetest.php config/module_ucoreleasetest.php
```

Every option is documented in the template.

## Development & Testing

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpcs
vendor/bin/phpstan analyse -c phpstan.neon
vendor/bin/phpstan analyse -c phpstan-dev.neon
```

`tests/fixtures/installation` is a SimpleSAMLphp installation (configuration directory and flat-file metadata with a
hosted IdP and two SPs, all made-up data) that the tests share.

### Sandbox

To run a SimpleSAMLphp with the module enabled
([simplesamlphp-sandbox](https://github.com/InformaticaUCO/simplesamlphp-sandbox)):

```bash
composer install
vendor/bin/sandbox up
vendor/bin/sandbox smoke
```

`sandbox/` holds the module's configuration for it.

## License

EUPL-1.2 — see [LICENSE](LICENSE).
