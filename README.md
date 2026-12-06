# SimpleSAMLphp Release Test Module (`ucoreleasetest`)

A SimpleSAMLphp 2.5+ module to know which attributes an Identity Provider releases to a Service Provider without a
login. It builds the IdP's `authproc` chain (`authproc.idp` in `config.php`, `authproc` in the hosted IdP metadata and
in the SP's metadata), runs it filter by filter on made-up user attributes and reports the result.

The module is under construction: it has the chain engine, release cases for PHPUnit and a CLI, the rules view and the
simulator.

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

A filter has a name only from `%name` in its own configuration, when the installed SimpleSAMLphp supports it
(`$filter->name`). Support is detected with `method_exists(ProcessingFilter::class, 'getFilterName')`, not by
version, so a patched SimpleSAMLphp works. Any other filter is unnamed and `$filter->label()` gives its class plus
priority. A `names` key left in `module_ucoreleasetest.php` is ignored.

`%name` on a filter when SimpleSAMLphp does not support it is an error in `$result->errors`, not an exception:
filters such as `core:AttributeAdd` treat unknown keys as attributes, so the name would be released to the SP.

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
`\SimpleSAML\Module\core\Auth\Process\AttributeAdd::class` are the same filter. In
`module_ucoreleasetest.php`, `skip.add` adds classes to the list and `skip` replaces it. An entry is `'class'` or
`'class' => 'reason'`:

```php
'skip.add' => ['mymodule:AskSecondFactor' => 'Redirects to the second factor page'],
```

A step whose output a real login does not repeat (a random value per login) runs, and is marked in the trace with its
reason; the attributes it produced show as *Example* in the Sent tab. `saml:TransientNameID` is marked by default;
`nonreproducible.add` in `module_ucoreleasetest.php` adds classes, as `'class' => 'reason'`. The PHPUnit differential
test skips the comparison of those values and still compares the rest of the release.

## Rules view

An admin page, under *Authproc rules* in SimpleSAMLphp's admin menu (`module.php/ucoreleasetest/rules`), lists the
chain in run order as one card per filter: origin (config.php, IdP or SP) as a coloured lane, priority, `%name` (the
class when unnamed) and the configuration as typed tokens, the same for core and custom filters. Three badges only:
*Does not load*, *%name unsupported* and *Skipped when simulating* (the reason on hover). Chips filter by origin and
by warnings, and the search box by text; both work as plain GET links without JavaScript. Each card links to the
filter test. Without an SP it shows the `config.php` and hosted IdP filters; pick an SP to add its own. Values whose
key contains `password`, `passwd`, `secret`, `dsn`, `key`, `token` or `credential` are masked.

A `core:AttributeLimit` whose list comes from the metadata (no list of its own, or `'default' => true`) shows the
`attributes` of the SP, or of the IdP, that it applies; the simulator's trace shows it on that step too.

It requires the admin login. `'rules.enabled' => false` in `module_ucoreleasetest.php` turns it off (404). `'allowed.ips'` (IPv4/IPv6 CIDR ranges) restricts every page of the module to those clients; others get a bare 403 before the login. It uses the client IP as Symfony resolves it, so forwarded headers count only from trusted proxies.

`describe()` is the engine operation behind it: the chain without building or running it.

```php
$description = $engine->describe('https://sp.example.org/sp'); // null: config and IdP filters only
$description->filters; // FilterEntry and raw configuration of each filter, in run order
```

## Simulator

An admin page (`module.php/ucoreleasetest/simulate`, also linked from the rules view for the SP shown) runs an SP's
chain on attributes typed as name and values rows, one value per line. A verdict row says whether access is allowed,
denied by a filter, the chain fails at a filter or the chain cannot be built (one card per filter that fails to
load, linking to its card in the rules view), with chips counting the attributes added (+), changed (~) and removed
(−) that filter the list. The *Sent* tab is a diff against the entered attributes: added, changed (previous values
struck), removed (grouped under the filter that removed them) and unchanged, with the last filter that touched each
attribute linked to its trace step. Above the attributes, the NameID the SP receives, decided as SimpleSAMLphp's SAML2
IdP does for a plain AuthnRequest (`Saml\NameId`): the format from the SP's `NameIDFormat`, else the IdP's, else
transient, and the value the chain set for that format, with the filter that set it; when none did, a random transient
value, marked as an example. *SAML assertion* shows the statement as the IdP would encode it, and *Trace* every
filter: what it added, changed or removed, or whether its precondition was false, it was skipped (with the reason) or
it failed (with the error and the attributes it received).

For an SP with `authorize:Authorize`, a denial names the filter and the attributes it blames, and nothing is sent. The engine runs the real filter, but its denial
throws instead of redirecting to the 403 page, so the trace ends there with status `Denied` and
`$result->authorizations` holds each filter's rules and outcome. A subclass of the filter would still redirect: add it to
`skip.add`.

Attributes can also be pasted as JSON or YAML (attribute name to list of values), which fills the rows without
running anything, or loaded from a shared user fixture (`users:` of the release cases). For the latter, set
`'cases.path'` in `module_ucoreleasetest.php` to a case file or a directory of them; the simulator lists each user
as `<file>: <user>`. Without the option, or when the path cannot be read, there is no fixture list.

Use made-up attributes only. The form is CSRF-protected and nothing entered is stored or logged. It requires the
admin login and follows `'enabled'` and `'allowed.ips'`.

*Download case* (in the verdict of a simulation that ran) gives `simulation.yaml`: a case with the SP, the
attributes of the submitted form and the released attributes as `expected`, in the format below. It is built from the
form at that moment, not from stored state, with the same serializer (`CaseSerializer`) the format has, so you can
commit it as a regression test. It is not offered when a filter failed or could not be loaded.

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
    nameId:                 # optional
      format: urn:oasis:names:tc:SAML:2.0:nameid-format:persistent
      value: student01      # not with the transient format
```

| Key | Required | Meaning |
| --- | --- | --- |
| `sp` | yes | The SP's entity ID |
| `user` | one of `user` and `attributes` | Key of a fixture in the file's `users` |
| `attributes` | one of `user` and `attributes` | The user's attributes, attribute name to a list of values |
| `expected` | no | The attributes the SP receives, in the same shape. Default: none |
| `absent` | no | Attributes the SP must not receive. The case fails if any is released, in either mode. An attribute in both `absent` and `expected` is a case file error |
| `mode` | no | `exact` (default): the SP receives the `expected` attributes and no others. `subset`: only the `expected` and `absent` attributes are checked |
| `ordered` | no | `true`: the values of an attribute must come in the listed order. Default `false`: order is ignored |
| `nameId` | no | The NameID the SP receives: `format`, and `value` when it is reproducible. Not checked when left out. A `value` with the transient format, which is random on every login, is a case file error. The failure output shows the expected and the released NameID |
| `description` | no | What the case checks. Shown first in the failure output |

`users` is per file: a case refers to the fixtures of its own file.

Values are strings, as SimpleSAMLphp releases them: quote numbers and booleans (`employeeNumber: ["1990"]`).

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

Under each differing attribute the message names the filters that added, changed or removed one of its values, in
run order: `touched by: core:AttributeAdd (50) at authproc.idp, ...`. An unnamed filter shows its class and priority.

The metadata is read from the flat files in the metadata directory, whatever `metadata.sources` in `config.php` says.
SimpleSAMLphp keeps its configuration in static state: each case loads the installation again and the state is cleared
after it.

## Release cases in CI

`vendor/bin/ucoreleasetest` runs the same cases without PHPUnit, so CI needs no PHP code:

```bash
vendor/bin/ucoreleasetest --config=config --metadata=metadata --cases=tests/release-cases
```

| Option | Meaning |
| --- | --- |
| `--config=<dir>` | Directory with the installation's `config.php` |
| `--metadata=<dir>` | Directory with the flat-file metadata |
| `--cases=<path>` | A case file, or a directory searched for `.yaml` and `.yml` files |
| `--golden=<dir>` | Compare what each case releases with its golden file in `<dir>` |
| `--write-golden` | Write the golden files instead of comparing, and delete those of no case (needs `--golden`) |
| `--require-names` | Fail when a filter has no name |

Exit codes: `0` all cases pass, `1` case failures or chain errors, `2` usage or case file errors.

Each case prints `PASS` or `FAIL`. A failing case shows its differences, the filters that touched each differing
attribute and any filter left out of the simulation:

```
FAIL students.yaml > https://sp.example.org/sp > student gets uid and mail
  missing:   eduPersonAffiliation: ["member"]
    touched by: core:AttributeAdd (50) at authproc.idp, core:AttributeLimit (70) at https://sp.example.org/sp
  skipped:   consent:Consent (85) at https://sp.example.org/sp: Interactive: it redirects

2 cases, 1 failed
```

Before the cases, the chain of every SP in the metadata is built, with or without cases, and every problem is listed
as `ERROR` and makes the run fail (exit code `1`):

- a filter that fails to load;
- a `%precondition` that does not parse: it is checked, never run;
- a `%name` the installed SimpleSAMLphp does not support;
- with `--require-names`, a filter without a name.

Two filters with the same name in one chain give a `WARN` and do not fail the run.

The output is plain text, with no colours, so it reads the same in a terminal and in a CI log.

### Golden files

A golden file records what an SP receives in one case: its attributes, with names and values sorted, and its NameID
(the format, and the value when it is reproducible: a transient NameID records the format only), so the same
configuration always gives the same file. They let a reviewer see in the pull request diff what changes for each SP.

```bash
# After changing the configuration: write the files and commit them with the change
vendor/bin/ucoreleasetest --config=config --metadata=metadata --cases=tests/release-cases \
    --golden=tests/golden --write-golden

# In CI: fail when the committed files are out of date
vendor/bin/ucoreleasetest --config=config --metadata=metadata --cases=tests/release-cases --golden=tests/golden
```

There is one file per case, at `<golden dir>/<case file without extension>/<case name as a slug>.json`, where the case
file path is relative to `--cases`. Each file also records its case file, relative to the golden directory. Without
`--write-golden` the command fails (exit `1`) when a file differs, printing the line diff and the command to update it
(`STALE`), when it does not exist (`MISSING`), or when a golden file written by a case file of the run matches none of
its cases because the case was renamed or deleted (`ORPHAN`). `--write-golden` deletes orphans and prints each one
(`DELETED`). A golden file whose recorded case file no longer exists (renamed or moved) counts as the run's own, so
after a rename or a move `--write-golden` rewrites or deletes it. Golden files of other existing case files and other
`.json` files are left alone, so the golden directory of a deleted case file is not detected: delete it by hand.

Because golden paths are relative to `--cases`, run a single case file or a subdirectory with `--golden` only when it
maps to the same golden directory as in the full run: a top-level case file, for example. When a case file maps to the
golden directory of another one (`--cases=cases/sub/sp-one.yaml` next to `cases/sp-one.yaml`), the run stops before
writing or deleting anything, with a case file error (exit `2`). Two cases whose names give the same slug in one case
file, or two case files that differ only in extension (`x.yaml` and `x.yml`), are also case file errors.

Review workflow: change the configuration, run with `--write-golden`, commit the changed golden files, and review their
diff in the pull request.

Do not put real users' data in case files: they are committed to the repository and shown in CI logs. Use made-up
users.

GitHub Actions:

```yaml
release-cases:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
    - uses: shivammathur/setup-php@v2
      with:
        php-version: '8.4'
    - run: composer install --no-interaction
    - run: vendor/bin/ucoreleasetest --config=config --metadata=metadata --cases=tests/release-cases
```

GitLab CI:

```yaml
release-cases:
  image: php:8.4-cli
  before_script:
    - apt-get update && apt-get install -y git unzip
    - curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
    - composer install --no-interaction
  script:
    - vendor/bin/ucoreleasetest --config=config --metadata=metadata --cases=tests/release-cases
```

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
tests/e2e/sandbox.sh   # the rules view lists the filters of sandbox/config; the simulator matches every real login
```

`sandbox/` holds a demo with made-up data: a chain of config.php filters (including `saml:SubjectID` and
`core:TargetedID`), three SPs with their own filters and `attributes` (`sandbox/metadata`), and release cases whose
users the simulator offers as fixtures (`sandbox/release-cases`). Every user of the release cases can log in to the
sandbox, with the password `<name>pass`.

The e2e script compares, for every demo SP, the sandbox's own SP and every demo user, a real login (a plain
AuthnRequest to the IdP) with the simulator. The released attributes must be the same, or both must deny the access
(`authorize:Authorize`). A difference names the user, the SP and the attribute. Adding an SP or a user to the demo
extends the comparison with no change to the script. If the sandbox runs with another `SSP_BASEURL`, pass it to the
script as `SANDBOX_URL`.

## License

EUPL-1.2 — see [LICENSE](LICENSE).
