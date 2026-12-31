# Changelog

All notable changes to `friendsofmago/mago-symfony` (formerly `alfredbez/mago-symfony`) are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Feature switches on `SymfonyExtension::plugins()`: `container`, `http`, `form`, `serializer`, `messenger`, `console`, `security`, `initializers` and `entryPoints`. Each one defaults to `true` and turns one group of providers and hooks in the `symfony` plugin on or off, so a host extension can take part of the Symfony support. With `container: false`, no container map is loaded and a bad container path doesn't fail registration.
- `environment` and `strictContainerServices` options on `SymfonyExtension::plugins()`. With `environment: false`, none of the `MAGO_SYMFONY_*` environment variables is read, so an exported variable or a bad path in one doesn't change or fail the analysis of a host extension. `strictContainerServices` turns `symfony/unknown-service-id` on or off without `MAGO_SYMFONY_STRICT_CONTAINER_SERVICES`.

### Changed

- Self-analysis runs on Mago `1.74.1`. The baseline now permits one `invalid-type-cast` finding, down from two. Relative to `0.1.0`, the baseline replaces `redundant-comparison`, `redundant-logical-operation`, and `redundant-null-coalesce` with `redundant-condition-given-docblock-type`, and removes `impossible-type-comparison` after Mago `1.64.0` resolved those three findings.

### Fixed

- The runtime tests account for HttpFoundation 7.4.26 reindexing locale arrays before selecting a fallback language.

- `SerializerReturnTypeProvider` only narrows `denormalize()` and `deserialize()` when the called method is declared in the `Symfony\Component\Serializer` namespace. A project denormalizer that declares its own `denormalize()`, such as one that returns an `int` timestamp for a date class, keeps its declared return type instead of being typed as an instance of `$type`.
- `TreeBuilderRootNodeIndex` is built by every worker on its first lookup of an analysis, instead of by a before-analysis hook. Mago runs before-analysis hooks in one worker only, so with `workers` unset or above `1` the other workers typed `getRootNode()` as `ArrayNodeDefinition` and results depended on which worker analyzed which file.
- `ContainerGetReturnTypeProvider` reads a named invalid-behavior flag by the parameter name of the called `get()` method, so `invalid_behavior:` on Drupal's container makes the return type nullable.
- `ContainerGetAccessHook` reads a named invalid-behavior flag the same way on single receivers and unions whose members agree on parameter #2's name (falling back to `invalidBehavior` when union members disagree), so `symfony/private-service-access` and `symfony/unknown-service-id` skip non-throwing `invalid_behavior:` calls on Drupal-style containers.
- `ContainerGetReturnTypeProvider` keeps Mago's own return type when a spread argument fills the id or flag position (`get(...$args)`, `get($id, ...$rest)`).

## [0.1.0] - 2026-12-03

First release under the `FriendsOfMago` organization (`friendsofmago/mago-symfony`), succeeding `alfredbez/mago-symfony`.

### Added

- Composer package `friendsofmago/mago-symfony` with `"replace": { "alfredbez/mago-symfony": "self.version" }` for drop-in migration.
- `SymfonyExtension::plugins()` public entrypoint and `resources/worker.php` worker script for standalone and composed extension workers.
- Zensical `0.1.1` documentation site deployed to GitHub Pages (`https://friendsofmago.github.io/mago-symfony/`) with `llms.txt`, `llms-full.txt`, and `tests/docs-test.php` docs-as-code verification across all PHP CI legs.
- CodSpeed walltime benchmark workflow running on pushes to `main` and pull requests.

### Changed

- Renamed diagnostic code prefixes from `alfredbez/symfony/*` to `symfony/*` (`symfony/private-service-access`, `symfony/unknown-service-id`, `symfony/unknown-console-argument`, `symfony/unknown-console-option`, `symfony/invalid-console-input-definition`) and `symfony-tree-builder-root/invalid-root-node-method`.
- Verified across PHP `8.1` through `8.5`, Symfony `6.4` and `7.x`, and Mago `1.60.2` through `1.62.0`.

## [Legacy alfredbez/mago-symfony releases]

### [1.0.1] - 2026-11-27

### Fixed

- `ContainerGetReturnTypeProvider` verifies exact case-sensitive `originalName` matching on unmapped class-name service IDs (without trimming leading backslashes), preventing lowercase service IDs such as `'logger'` from matching unrelated global classes.
- Replaced PHP 8.0-style `$id === '&'` token checks in `TreeBuilderReturnIssueFilter` and `ConsoleCommandArgumentsHook` with `TokenHelper::isAmpersand()` covering PHP 8.1+ ampersand token constants.
- `TreeBuilderReturnIssueFilter` accepts unparameterized `@return` docblocks, closure and arrow-function return declarations (with per-file token caching), and all eight concrete Symfony `NodeDefinition` root classes while keeping explicit generic mismatches, inherited generic mismatches, wrong concrete node classes, and reference or conditional rebindings reported.
- `TreeBuilderRootNodeIndex` resolves non-namespaced global `TreeBuilder` symbols while filtering PHP internals.
- `ConsoleCommandDefinition` and `ConsoleCommandArgumentsHook` resolve class-constant option and argument names, treat safe read-only getters such as `getName()` as complete, report empty or `'0'` option names, dash-only shortcuts, non-empty `suggestedValues` on non-value modes, and `getArgument('')`, replace earlier definitions on `$this->setDefinition()` (supporting `new InputDefinition([...])`, aliased imports, aliased `$this`, and short-circuit operand order), and honor `hasOption()` / `hasArgument()` dominance guards.
- `RequiredInitializerProvider` and `RequiredPropertyInitializationProvider` require `public` non-static `#[Required]` methods and reject bare scalar, array, mixed, trait, or enum `#[Required]` properties unless an `#[Autowire*]` property attribute is present (while keeping unloaded external class types injectable).
- Documented `-d memory_limit=512M` worker headroom and Console default-option discovery scope in `README.md`.

### [1.0.0] - 2026-11-26

First stable release targeting PHP `8.1` through `8.6`, Mago `^1.60.2` (verified on `1.60.2` and `1.61.0`), and Symfony `^6.4 || ^7.0`.

### Added

- `Symfony\Component\Console\Command\Command::initialize()` class initializer support for `check-property-initialization = true`.
- Property initialization support for non-readonly public writable properties carrying `#[Symfony\Contracts\Service\Attribute\Required]` (`AutowireRequiredPropertiesPass`), while keeping private, protected, readonly, static, and non-`#[Required]` properties checked.
- Method-level Symfony entry points for `find-unused-definitions = true`: method attributes (`#[Route]`, `#[AsEventListener]`, `#[AsMessageHandler]`, `#[Callback]`, `#[Required]`) and standard lifecycle methods on `Command`, `AbstractType`, `ConstraintValidator`, `Voter`, `ConfigurationInterface`, `ExtensionInterface`, `CompilerPassInterface`, `EventSubscriberInterface`, and `ServiceSubscriberInterface`.
- Explicit PHP extension requirements (`ext-dom`, `ext-libxml`, `ext-tokenizer`, `ext-xmlreader`) in `composer.json`.
- Compatibility and SemVer policy in `README.md`, `@internal` markers on internal analyzer plugins and providers, and `[extension-hosts.symfony] environment` configuration docs.
- Bounded self-analysis gate (`mago-self.toml` and `tools/self-analyze-gate.php`) and floor-compatible PHP `8.1`/`8.2` plus pinned Mago `1.60.2` and `1.61.0` CI lanes.

### Changed

- Explicitly configured invalid `MAGO_SYMFONY_CONTAINER_XML` or `MAGO_SYMFONY_CONTAINER_MAP` paths now report a clear error to stderr and fail worker registration cleanly without corrupting the worker stdout protocol. Invalid `MAGO_SYMFONY_USER_CLASS` values now warn on stderr while leaving `getUser()` unnarrowed. Absent auto-discovery files remain silent.
- `tools/corpus-run.php` runs the production `bin/mago-symfony-worker` binary with Xdebug and PCOV disabled.

### Fixed

- `SerializerInterface::deserialize()` and `DenormalizerInterface::denormalize()` resolve non-literal `class-string<T>` type arguments to `T`.
- `Request::getPreferredLanguage()` narrows keyed arrays containing a required `0` string entry to `string` instead of reading a non-existent SDK property.
- `TreeBuilderReturnIssueFilter` suppresses `ArrayNodeDefinition<TreeBuilder<...>>` vs `ArrayNodeDefinition<null>` parent mismatches when the enclosing method or function has a proven unparameterized native `: ArrayNodeDefinition` return type, while keeping explicit `@return ArrayNodeDefinition<null>`, inherited generic mismatches, wrong concrete node classes, and conditional rebindings reported.
- `TreeBuilderRootNodeIndex` resolves workspace-relative files when the worker runs from a subdirectory containing a Mago config file.

### [0.1.3] - 2026-11-25

### Fixed

- Console command declaration validation checks literal `InputArgument` (`1..7`) and `InputOption` (`1..31`) bitmask bounds, signed/base-prefixed integer literals, and `setDefinition()` definitions against Symfony runtime rules while keeping dynamic modes conservative.
- Console option declarations mirror Symfony's single leading `--` strip instead of `ltrim(..., '-')`, keeping single-dash option names such as `-dash` aligned with exact `getOption()` lookups, reporting stripped mismatches and empty option names, and preserving `VALUE_NEGATABLE` (`no-*`) and `--known` checks.
- Default application console options are derived from the analyzed `Symfony\Component\Console\Application` class (plus `Symfony\Bundle\FrameworkBundle\Console\Application` when present in the codebase) rather than unconditionally whitelisting `silent`, `env`, `no-debug`, and `profile`, while preserving command-local declarations.
- Symfony 7 `TreeBuilder` return filtering uses path-sensitive control-flow analysis so conditional or exception-path rebindings with a reachable incompatible root type keep Mago's native `invalid-return-statement` diagnostic, while dominated compatible returns stay clean.

### [0.1.2] - 2026-11-25

### Fixed

- Console command validation inspects non-overridable local constructor helpers recursively instead of skipping validation whenever `__construct()` calls any method on `$this`, while preserving conservative skips for constructor-configured inputs, custom parents, trait overrides, anonymous-class constructor arguments, and overridable or unresolved helpers.
- `$input->getOption()` validates exact runtime option keys instead of stripping leading dashes, reporting dashed lookups such as `--known` and `--verbose` while keeping normalized `addOption()` and `InputOption` declarations working with plain lookup keys.

### [0.1.1] - 2026-11-24

### Fixed

- Console command validation reports undeclared `getArgument()` calls on option-only commands and undeclared `getOption()` calls on argument-only commands while preserving default `command` and application options and skipping constructor-configured commands.
- `TreeBuilder::getRootNode()` resolves concrete non-array root node types (`ScalarNodeDefinition`, `EnumNodeDefinition`, `IntegerNodeDefinition`, and siblings) from constructor literals and template parameters while avoiding duplicate diagnostics with `invalid-root-node-method` and leaving ambiguous or rebound spans conservative.
- Documented the compiled container XML and JSON map boundary for class-name aliases, decorators, and raw service IDs.

### [0.1.0] - 2026-11-22

Version `0.1.0` targets Mago `^1.60.2` (verified on `1.60.2` and `1.61.0`) and Symfony `^6.4 || ^7.0`.

### Added

- Production worker entrypoint `bin/mago-symfony-worker` registered under Composer `bin`, with automatic `vendor/autoload.php` discovery for both installed-dependency and local-checkout execution.
- Dist archive hygiene via `.gitattributes` (`export-ignore`) and Packagist-ready `composer.json` metadata.
- Compiled container XML loader (`MAGO_SYMFONY_CONTAINER_XML` and `var/cache/dev/*Container.xml` auto-discovery) plus JSON service map fallback (`MAGO_SYMFONY_CONTAINER_MAP` and `.mago/symfony-container.json`) for `ContainerInterface`, `Container`, `ContainerBuilder`, `ServiceLocator`, and `ServiceProviderInterface`.
- Container service visibility and strict ID checks (`alfredbez/symfony/private-service-access` and opt-in `MAGO_SYMFONY_STRICT_CONTAINER_SERVICES=1` `alfredbez/symfony/unknown-service-id`), respecting invalid-reference flags and test containers.
- Typed parameter lookup resolution for `ParameterBagInterface::get()`, `ContainerInterface::getParameter()`, and `AbstractController::getParameter()`.
- Config `TreeBuilder`, `NodeBuilder`, `NodeDefinition::end()`, prototypes, `setNodeClass()` custom node mappings, custom `NodeBuilder` subclasses, non-array root validation (`alfredbez/symfony/invalid-root-node-method`), and Symfony 7 `TreeBuilder` return issue filtering.
- Console command argument and option validation (`alfredbez/symfony/unknown-console-argument`, `alfredbez/symfony/unknown-console-option`, `alfredbez/symfony/invalid-console-input-definition`) and built-in helper narrowing on `HelperSet::get()` and `Command::getHelper()`.
- HTTP Foundation return-type providers for `HeaderBag::get()`, `ParameterBag::getEnum()`, `InputBag::getEnum()`, `Request::getRequestFormat()`, `Request::getPreferredFormat()`, `Request::getPreferredLanguage()`, and `ResponseHeaderBag::getCookies()`.
- HttpKernel `ControllerEvent::getAttributes()` and `ControllerArgumentsEvent::getAttributes()` return-type narrowing for concrete attribute class names.
- Form `FormInterface::getErrors()` generic `FormErrorIterator<FormError>` return-type provider.
- Serializer `SerializerInterface::deserialize()` and `DenormalizerInterface::denormalize()` return-type resolution, including `Foo[]` and `Foo[][]` array notation.
- Messenger `WrappedExceptionsInterface::getWrappedExceptions()` and `WrappedExceptionsTrait::getWrappedExceptions()` return-type narrowing for concrete class filters.
- Configurable Security `getUser()` narrowing via `MAGO_SYMFONY_USER_CLASS`.
- Lifecycle class initializers for `AbstractController::setContainer()`, `ConstraintValidator::initialize()`, `InputAwareHelper::setInput()`, and methods carrying `#[Symfony\Contracts\Service\Attribute\Required]`.
- Pinned conformance catalog (`spec/catalog.json` with 27 cases), Symfony 6.4 and 7.4 runtime tests, pinned OSS corpus regression harness, and CodSpeed benchmarks.

### Changed

- Documentation rewritten for first-time setup: badges, copy-paste worker configuration, container data table, check and feature tables, and suppression examples.
