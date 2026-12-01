<?php

declare(strict_types=1);

namespace AlfredBez\MagoSymfony\Analyzer;

use AlfredBez\MagoSymfony\Analyzer\Providers\ConfigEndReturnTypeProvider;
use AlfredBez\MagoSymfony\Analyzer\Providers\RootNodeReturnTypeProvider;
use AlfredBez\MagoSymfony\Analyzer\Providers\TreeBuilderReturnIssueFilter;
use AlfredBez\MagoSymfony\Analyzer\Providers\TreeBuilderRootNodeHook;
use AlfredBez\MagoSymfony\Analyzer\Providers\TreeBuilderRootNodeIndex;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;

/**
 * Types `symfony/config` `TreeBuilder` and fluent node chains without disabling
 * provider memoization on the main Symfony plugin.
 *
 * @internal
 */
final class TreeBuilderRootTypePlugin implements Plugin
{
    public function __construct(
        private readonly TreeBuilderRootNodeIndex $index,
    ) {}

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(
            identifier: 'alfredbez/symfony-tree-builder-root',
            name: 'Symfony TreeBuilder Root',
            description: 'Types Symfony Config TreeBuilder root nodes, fluent node chains, and return paths.',
            defaultEnabled: true,
        );
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerBeforeAnalysisHook($this->index);
        $registry->registerMethodReturnTypeProvider(new RootNodeReturnTypeProvider($this->index));
        $registry->registerMethodReturnTypeProvider(new ConfigEndReturnTypeProvider());
        $registry->registerMethodCallAnalysisHook(new TreeBuilderRootNodeHook($this->index));
        $registry->registerIssueFilterHook(new TreeBuilderReturnIssueFilter());
    }
}
