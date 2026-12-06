# SimpleSAMLphp Release Test Module (`ucoreleasetest`)

A SimpleSAMLphp 2.5+ module to know which attributes an Identity Provider releases to a Service Provider without a
login. It builds the IdP's `authproc` chain (`authproc.idp` in `config.php`, `authproc` in the hosted IdP metadata and
in the SP's metadata), runs it filter by filter on made-up user attributes and reports the result.

The module is under construction: it has the chain engine, with no CLI or pages yet.

```php
$engine = new \SimpleSAML\Module\ucoreleasetest\Engine\ChainEngine(
    \SimpleSAML\Configuration::getInstance(),
    \SimpleSAML\Metadata\MetaDataStorageHandler::getMetadataHandler(),
);
$result = $engine->run('https://sp.example.org/sp', ['uid' => ['student01']]);
$result->attributes; // what the SP receives
$result->filters;    // origin, priority and class of each filter, in run order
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
```

`sandbox/` holds the module's configuration for it.

## License

EUPL-1.2 — see [LICENSE](LICENSE).
