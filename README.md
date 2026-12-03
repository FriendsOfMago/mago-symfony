# friendsofmago/mago-symfony

[![ci](https://github.com/FriendsOfMago/mago-symfony/actions/workflows/ci.yml/badge.svg)](https://github.com/FriendsOfMago/mago-symfony/actions/workflows/ci.yml)
[![Packagist version](https://img.shields.io/packagist/v/friendsofmago/mago-symfony.svg)](https://packagist.org/packages/friendsofmago/mago-symfony)
[![Packagist downloads](https://img.shields.io/packagist/dt/friendsofmago/mago-symfony.svg)](https://packagist.org/packages/friendsofmago/mago-symfony)
![PHP](https://img.shields.io/badge/php-%5E8.1-777BB4)
[![Mago](https://img.shields.io/badge/mago-%5E1.60.2-blue)](https://github.com/carthage-software/mago)
[![Symfony](https://img.shields.io/badge/symfony-6.4%20%7C%207.x-black)](https://symfony.com)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![CodSpeed](https://img.shields.io/endpoint?url=https://codspeed.io/badge.json)](https://app.codspeed.io/FriendsOfMago/mago-symfony?utm_source=badge)

Symfony static analysis extension for [Mago](https://github.com/carthage-software/mago). It resolves types and reports Symfony-specific mistakes across the container, config builders, console commands, lifecycle hooks, and HTTP, Form, Serializer, Messenger, and Security APIs.

Documentation: <https://friendsofmago.github.io/mago-symfony/>

## Installation

Requires PHP 8.1 or newer with `ext-tokenizer`, Mago `^1.60.2`, and Symfony `^6.4 || ^7.0`. Compiled XML container dumps also require `ext-dom`, `ext-libxml`, and `ext-xmlreader`.

```shell
composer require --dev friendsofmago/mago-symfony
```

Register the worker in `mago.toml`:

```toml
[source]
includes = ["vendor/symfony", "vendor/psr"]

[extension-hosts.symfony]
command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "-d", "memory_limit=512M", "vendor/friendsofmago/mago-symfony/resources/worker.php"]
workers = 1
# Optional. Configure container dumps, strict service checks, or a Security user class.
# environment = {
#     MAGO_SYMFONY_CONTAINER_XML = "var/cache/dev/App_KernelDevDebugContainer.xml",
#     MAGO_SYMFONY_USER_CLASS = "App\\Entity\\User",
#     MAGO_SYMFONY_STRICT_CONTAINER_SERVICES = "1",
# }
```

Validate the worker and run the analyzer:

```shell
vendor/bin/mago extension validate
vendor/bin/mago analyze
```

## Documentation

- [Install](https://friendsofmago.github.io/mago-symfony/setup/install/) covers prerequisites, `[source] includes`, and custom vendor layouts.
- [Configuration](https://friendsofmago.github.io/mago-symfony/setup/configuration/) documents environment variables, container XML and JSON resolution order, diagnostic suppression, and SemVer policy.
- [The worker](https://friendsofmago.github.io/mago-symfony/setup/worker/) explains worker entry points, PHP flags, and stream handling.
- [Composing extensions](https://friendsofmago.github.io/mago-symfony/setup/composition/) shows how to combine `SymfonyExtension::create()` or `SymfonyExtension::plugins()` with other Mago extensions in one worker.
- [Container](https://friendsofmago.github.io/mago-symfony/analyzer/container/), [Console](https://friendsofmago.github.io/mago-symfony/analyzer/console/), [Config TreeBuilder](https://friendsofmago.github.io/mago-symfony/analyzer/config-tree-builder/), [HTTP, Form, Serializer, and Security](https://friendsofmago.github.io/mago-symfony/analyzer/http-and-serializer/), and [Lifecycle and entry points](https://friendsofmago.github.io/mago-symfony/analyzer/di-attributes/) cover every provider and hook.
- [Diagnostics](https://friendsofmago.github.io/mago-symfony/analyzer/diagnostics/) lists all six diagnostic codes, their defaults, and suppression syntax.
- [Development](https://friendsofmago.github.io/mago-symfony/development/) and [Limitations](https://friendsofmago.github.io/mago-symfony/limitations/) cover local checks, corpus runs, and design boundaries.

## License

MIT. See [LICENSE](LICENSE).
