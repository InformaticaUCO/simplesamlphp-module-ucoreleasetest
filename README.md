# SimpleSAMLphp Release Test Module (`ucoreleasetest`)

A SimpleSAMLphp 2.5+ module to know which attributes an Identity Provider releases to a Service Provider without a
login. It builds the IdP's `authproc` chain (`authproc.idp` in `config.php`, `authproc` in the hosted IdP metadata and
in the SP's metadata), runs it filter by filter on made-up user attributes and reports the result.

The module is under construction: it has the chain engine, the rules view and the simulator.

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

## Rules view

An admin page, under *Authproc rules* in SimpleSAMLphp's admin menu (`module.php/ucoreleasetest/rules`), lists the
chain in run order: priority, name (class plus priority when unnamed), class, origin and raw configuration of each
filter. Without an SP it shows the `config.php` and hosted IdP filters; pick an SP to add its own. Values whose key
contains `password`, `passwd`, `secret`, `dsn`, `key`, `token` or `credential` are masked.

It requires the admin login. `'rules.enabled' => false` in `module_ucoreleasetest.php` turns it off (404). `'allowed.ips'` (IPv4/IPv6 CIDR ranges) restricts every page of the module to those clients; others get a bare 403 before the login. It uses the client IP as Symfony resolves it, so forwarded headers count only from trusted proxies.

`describe()` is the engine operation behind it: the chain without building or running it.

```php
$description = $engine->describe('https://sp.example.org/sp'); // null: config and IdP filters only
$description->filters; // FilterEntry and raw configuration of each filter, in run order
```

## Simulator

An admin page (`module.php/ucoreleasetest/simulate`, also linked from the rules view for the SP shown) runs an SP's
chain on attributes typed as name and values rows, one value per line. It shows the released attributes, each value
with the filter that produced it, and a trace of every filter: what it added, changed or removed, or whether its
precondition was false, it was skipped (with the reason) or it failed (with the error and the attributes it
received). Filters that fail to load are listed instead of a result.

For an SP with `authorize:Authorize`, it shows the filter's rules and whether the user is allowed or denied, and on a
denial the attributes the filter blames and no released attributes. The engine runs the real filter, but its denial
throws instead of redirecting to the 403 page, so the trace ends there with status `Denied` and
`$result->authorizations` holds each filter's rules and outcome. A subclass of the filter would still redirect: add it to
`skip.add`.

Use made-up attributes only. The form is CSRF-protected and nothing entered is stored or logged. It requires the
admin login and follows `'enabled'` and `'allowed.ips'`.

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
tests/e2e/sandbox.sh   # the rules view lists the filters of sandbox/config; the simulator matches a real login
```

`sandbox/` holds the module's configuration for it and two named filters for the e2e script.

## License

EUPL-1.2 — see [LICENSE](LICENSE).
