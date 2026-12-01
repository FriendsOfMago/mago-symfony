<?php

declare(strict_types=1);

namespace AlfredBez\MagoSymfony;

use AlfredBez\MagoSymfony\Analyzer\Providers\TreeBuilderRootNodeIndex;
use AlfredBez\MagoSymfony\Analyzer\SymfonyPlugin;
use AlfredBez\MagoSymfony\Analyzer\TreeBuilderRootTypePlugin;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Extension;

final class SymfonyExtension
{
    public const VERSION = '1.0.1';

    private function __construct() {}

    public static function create(): Extension
    {
        return new Extension(
            identifier: 'alfredbez/mago-symfony',
            name: 'Symfony',
            version: self::VERSION,
            analyzerPlugins: self::plugins(),
        );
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
