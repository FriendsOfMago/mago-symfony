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
