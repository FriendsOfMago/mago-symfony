# Composing extensions

Follow this guide to run `friendsofmago/mago-symfony` alongside other Mago extensions, such as `friendsofmago/mago-phpunit` or `drupal/mago`, in one worker process.

Using one custom worker file lets all extensions share a single PHP worker pool instead of spawning one pool per `[extension-hosts.*]` table.

## Pass extensions to Mago\Sdk\Worker

Use `MagoSymfony\SymfonyExtension::create()` when you want default Symfony extension configuration from environment variables and auto-discovery.

1. Create `.mago/worker.php` in your project:

```php
<?php

declare(strict_types=1);

use Mago\Sdk\Worker;
use MagoSymfony\SymfonyExtension;

ini_set('display_errors', 'stderr');

ob_start(static function (string $output): string {
    if ($output !== '') {
        fwrite(STDERR, $output);
    }

    return '';
}, 1);

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    (new Worker(
        SymfonyExtension::create(),
        // Add other Mago\Sdk\Extension instances here, such as:
        // MagoPHPUnit\PHPUnitExtension::create(),
        // DrupalMago\DrupalExtension::create(),
    ))->run();
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    fflush(STDERR);
    exit(1);
}
```

2. Point `mago.toml` at your custom worker instead of registering separate extension hosts:

```toml
[extension-hosts.project]
command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "-d", "memory_limit=512M", ".mago/worker.php"]
workers = 1
```

3. Validate that Mago loads every extension without duplicate identifiers:

```shell
vendor/bin/mago extension validate
vendor/bin/mago extension list
```

## Configure plugins with SymfonyExtension::plugins()

Use `MagoSymfony\SymfonyExtension::plugins()` when you build your own `Mago\Sdk\Extension` or pass explicit options instead of environment variables.

The method signature is:

```php
SymfonyExtension::plugins(
    bool $treeBuilder = true,
    ?bool $containerAutoDiscovery = null,
    ?string $containerXml = null,
    ?string $containerMap = null,
    ?string $userClass = null,
    bool $container = true,
    bool $http = true,
    bool $form = true,
    bool $serializer = true,
    bool $messenger = true,
    bool $console = true,
    bool $security = true,
    bool $initializers = true,
    bool $entryPoints = true,
    bool $environment = true,
    ?bool $strictContainerServices = null,
): array
```

Pass the parameters by name.

| Parameter | Purpose |
| --- | --- |
| `$treeBuilder` | Includes `TreeBuilderRootTypePlugin` when `true`. Set to `false` to skip `TreeBuilder` analysis. |
| `$containerAutoDiscovery` | Enables auto-discovery of `.mago/symfony-container.json` and `var/cache/{dev,test}/*Container.xml` when `true` or `null`. Pass `false` to disable auto-discovery. |
| `$containerXml` | Explicit path to a compiled container XML file. Overrides environment variables and auto-discovery. |
| `$containerMap` | Explicit path to a JSON container map or `.xml` dump. Used when `$containerXml` is unset. |
| `$userClass` | Explicit `UserInterface` implementation FQCN. Overrides `MAGO_SYMFONY_USER_CLASS`. |
| `$environment` | Reads the `MAGO_SYMFONY_*` [environment variables](configuration.md#environment-variables) when `true`. Pass `false` to ignore them. Container auto-discovery still runs unless `$containerAutoDiscovery` or `$container` is `false`. |
| `$strictContainerServices` | Turns [`symfony/unknown-service-id`](../analyzer/diagnostics.md#symfonyunknown-service-id) on or off. When `null`, `MAGO_SYMFONY_STRICT_CONTAINER_SERVICES` decides, or the diagnostic stays off when `$environment` is `false`. |

Explicit parameters override the matching environment variables. A parameter left unset falls back to its environment variable. So a `MAGO_SYMFONY_CONTAINER_XML` exported in the shell for Symfony work also applies to an extension that embeds `mago-symfony`, and a bad path in it fails `mago analyze`. This happens even when the `symfony` plugin is turned off in `[analyzer]`, because Mago calls `register()` on every plugin of an extension. An extension that embeds `mago-symfony` should pass `environment: false`.

Example custom worker combining Symfony plugins with project-specific plugins in one `Mago\Sdk\Extension`:

```php
<?php

declare(strict_types=1);

use Mago\Sdk\Extension;
use Mago\Sdk\Worker;
use MagoSymfony\SymfonyExtension;

ini_set('display_errors', 'stderr');
ob_start(static function (string $output): string {
    if ($output !== '') {
        fwrite(STDERR, $output);
    }

    return '';
}, 1);

require dirname(__DIR__) . '/vendor/autoload.php';

$extension = new Extension(
    identifier: 'app/mago-extensions',
    name: 'App Extensions',
    version: '1.0.0',
    analyzerPlugins: [
        ...SymfonyExtension::plugins(
            containerXml: dirname(__DIR__) . '/var/cache/dev/App_KernelDevDebugContainer.xml',
            userClass: 'App\\Entity\\User',
        ),
        // Add custom Mago\Sdk\Analyzer\Plugin instances here.
    ],
);

(new Worker($extension))->run();
```

### Feature switches

The nine `bool` parameters from `$container` to `$entryPoints` turn groups of providers and hooks in the `symfony` plugin on or off. They all default to `true`. `plugins()` always returns the `symfony` plugin, even with every feature off, so `[analyzer]` settings that name `symfony` keep working. Turning off `$container` or `$security` also stops the environment variables of that feature from being read.

| Parameter | Providers and hooks |
| --- | --- |
| `$container` | `ContainerInterface::get()` and `getParameter()` types, [`symfony/private-service-access`](../analyzer/diagnostics.md#symfonyprivate-service-access), and [`symfony/unknown-service-id`](../analyzer/diagnostics.md#symfonyunknown-service-id). When `false`, no container map is loaded, and `$containerAutoDiscovery`, `$containerXml`, `$containerMap`, `MAGO_SYMFONY_CONTAINER_XML` and `MAGO_SYMFONY_CONTAINER_MAP` are ignored. |
| `$http` | HttpFoundation `HeaderBag`, `ParameterBag`, `InputBag`, `Request` and `ResponseHeaderBag` types, and HttpKernel controller event `getAttributes()`. |
| `$form` | `FormInterface::getErrors()`. |
| `$serializer` | `SerializerInterface::deserialize()` and `DenormalizerInterface::denormalize()`. |
| `$messenger` | Messenger `getWrappedExceptions()`. |
| `$console` | Console helper types and the `symfony/unknown-console-argument`, `symfony/unknown-console-option` and `symfony/invalid-console-input-definition` checks. |
| `$security` | Security `getUser()` narrowing to `$userClass` or `MAGO_SYMFONY_USER_CLASS`. |
| `$initializers` | Class initializers (`AbstractController::setContainer()`, `Command::initialize()`, `#[Required]` methods and others) and `#[Required]` property handling for `check-property-initialization`. |
| `$entryPoints` | Entry points for `find-unused-definitions` (`#[Route]`, `#[AsEventListener]`, Console and Form lifecycle methods and others). |

A host extension that types the container itself can turn off the container and Console features and keep the rest:

```php
use MagoSymfony\SymfonyExtension;

$plugins = SymfonyExtension::plugins(
    treeBuilder: false,
    container: false,
    console: false,
    environment: false,
);
```

## Avoid duplicate registrations

Mago rejects a worker if two extensions register the same extension identifier, linter rule code, or analyzer plugin identifier.

- If you compose `SymfonyExtension::create()` or `SymfonyExtension::plugins()` in `.mago/worker.php`, remove any separate `[extension-hosts.symfony]` block from `mago.toml`.
- If you also compose `drupal/mago`, omit `friendsofmago/mago-phpunit` when `drupal/mago` already bundles its PHPUnit plugin.
