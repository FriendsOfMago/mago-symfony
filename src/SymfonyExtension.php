<?php

declare(strict_types=1);

namespace MagoSymfony;

use Composer\InstalledVersions;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Extension;
use MagoSymfony\Analyzer\Providers\TreeBuilderRootNodeIndex;
use MagoSymfony\Analyzer\SymfonyPlugin;
use MagoSymfony\Analyzer\TreeBuilderRootTypePlugin;

final class SymfonyExtension
{
    private const PACKAGE = 'friendsofmago/mago-symfony';

    private function __construct() {}

    public static function create(): Extension
    {
        return new Extension(
            identifier: self::PACKAGE,
            name: 'Symfony',
            version: self::resolveVersion(),
            analyzerPlugins: self::plugins(),
        );
    }

    private static function resolveVersion(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            $pretty = InstalledVersions::getPrettyVersion(self::PACKAGE);
            if ($pretty !== null && $pretty !== '' && $pretty !== '1.0.0+no-version-set') {
                return $pretty;
            }
        }

        return 'unknown';
    }

    /**
     * Builds the analyzer plugins with explicit options.
     *
     * Each feature switch turns one group of providers and hooks in the
     * `symfony` plugin on or off. The `symfony` plugin is always returned,
     * even with every feature off, so `[analyzer]` settings that name it stay
     * valid.
     *
     * @param bool $treeBuilder Adds the `symfony-tree-builder-root` plugin.
     * @param bool $container Types `ContainerInterface::get()` and `getParameter()`, and reports private and unknown service IDs. When false, no container map is loaded.
     * @param bool $http Types HttpFoundation request, header and parameter bags, and HttpKernel controller event attributes.
     * @param bool $form Types `FormInterface::getErrors()`.
     * @param bool $serializer Types `SerializerInterface::deserialize()` and `DenormalizerInterface::denormalize()`.
     * @param bool $messenger Types Messenger `getWrappedExceptions()`.
     * @param bool $console Types Console helpers and checks command arguments and options.
     * @param bool $security Narrows Security `getUser()` to the configured user class.
     * @param bool $initializers Registers Symfony class initializers and `#[Required]` property handling.
     * @param bool $entryPoints Registers Symfony entry points for unused-definition checks.
     * @param bool $environment Reads the `MAGO_SYMFONY_*` environment variables. When false, none of them is read.
     * @param ?bool $strictContainerServices Turns `symfony/unknown-service-id` on or off. Null leaves it to `MAGO_SYMFONY_STRICT_CONTAINER_SERVICES`, or off when `$environment` is false.
     *
     * @return list<Plugin>
     */
    public static function plugins(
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
    ): array {
        $plugins = [
            new SymfonyPlugin(
                containerAutoDiscovery: $containerAutoDiscovery,
                containerXml: $containerXml,
                containerMap: $containerMap,
                userClass: $userClass,
                container: $container,
                http: $http,
                form: $form,
                serializer: $serializer,
                messenger: $messenger,
                console: $console,
                security: $security,
                initializers: $initializers,
                entryPoints: $entryPoints,
                environment: $environment,
                strictContainerServices: $strictContainerServices,
            ),
        ];

        if ($treeBuilder) {
            $plugins[] = new TreeBuilderRootTypePlugin(new TreeBuilderRootNodeIndex());
        }

        return $plugins;
    }
}
