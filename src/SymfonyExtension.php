<?php

declare(strict_types=1);

namespace AlfredBez\MagoSymfony;

use AlfredBez\MagoSymfony\Analyzer\Providers\TreeBuilderRootNodeIndex;
use AlfredBez\MagoSymfony\Analyzer\SymfonyPlugin;
use AlfredBez\MagoSymfony\Analyzer\TreeBuilderRootTypePlugin;
use Composer\InstalledVersions;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Extension;

final class SymfonyExtension
{
    public const VERSION = '1.0.1';

    private const PACKAGE_NAME = 'alfredbez/mago-symfony';

    private function __construct() {}

    public static function create(): Extension
    {
        return new Extension(
            identifier: self::PACKAGE_NAME,
            name: 'Symfony',
            version: self::resolveVersion(),
            analyzerPlugins: self::plugins(),
        );
    }

    private static function resolveVersion(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE_NAME)) {
            $pretty = InstalledVersions::getPrettyVersion(self::PACKAGE_NAME);
            if ($pretty !== null && $pretty !== '' && $pretty !== '1.0.0+no-version-set') {
                return $pretty;
            }
        }

        return self::VERSION;
    }

    /**
     * @return list<Plugin>
     */
    public static function plugins(
        bool $treeBuilder = true,
        ?bool $containerAutoDiscovery = null,
        ?string $containerXml = null,
        ?string $containerMap = null,
        ?string $userClass = null,
    ): array {
        $plugins = [
            new SymfonyPlugin(
                containerAutoDiscovery: $containerAutoDiscovery,
                containerXml: $containerXml,
                containerMap: $containerMap,
                userClass: $userClass,
            ),
        ];

        if ($treeBuilder) {
            $plugins[] = new TreeBuilderRootTypePlugin(new TreeBuilderRootNodeIndex());
        }

        return $plugins;
    }
}
