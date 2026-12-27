<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer;

use Mago\Sdk\Analyzer\ClassTarget;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use MagoSymfony\Analyzer\Providers\ConsoleCommandArgumentsHook;
use MagoSymfony\Analyzer\Providers\ConsoleHelperReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\ContainerAnalysisCache;
use MagoSymfony\Analyzer\Providers\ContainerGetAccessHook;
use MagoSymfony\Analyzer\Providers\ContainerGetReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\ControllerAttributesReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\FormGetErrorsReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\HeaderBagGetReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\ParameterBagEnumReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\ParameterReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\RequestFormatReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\RequestPreferredLanguageReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\RequiredInitializerProvider;
use MagoSymfony\Analyzer\Providers\RequiredPropertyIssueFilter;
use MagoSymfony\Analyzer\Providers\ResponseHeaderBagCookiesReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\SecurityUserReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\SerializerReturnTypeProvider;
use MagoSymfony\Analyzer\Providers\ServiceClassMap;
use MagoSymfony\Analyzer\Providers\WrappedExceptionsReturnTypeProvider;

/**
 * Registers the Symfony providers and hooks. Each feature switch turns one
 * group of them on or off; see SymfonyExtension::plugins() for the groups.
 *
 * @internal
 */
final class SymfonyPlugin implements Plugin
{
    public function __construct(
        private readonly ?bool $containerAutoDiscovery = null,
        private readonly ?string $containerXml = null,
        private readonly ?string $containerMap = null,
        private readonly ?string $userClass = null,
        private readonly bool $container = true,
        private readonly bool $http = true,
        private readonly bool $form = true,
        private readonly bool $serializer = true,
        private readonly bool $messenger = true,
        private readonly bool $console = true,
        private readonly bool $security = true,
        private readonly bool $initializers = true,
        private readonly bool $entryPoints = true,
        private readonly bool $environment = true,
        private readonly ?bool $strictContainerServices = null,
    ) {}

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(
            identifier: 'symfony',
            name: 'Symfony',
            description: 'Types container services, HTTP/Form/Serializer contracts, and Console commands.',
            defaultEnabled: true,
        );
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->enableProviderMemoization();
        if ($this->container) {
            $load = fn(): ServiceClassMap => ServiceClassMap::fromOptions(
                autoDiscovery: $this->containerAutoDiscovery ?? true,
                containerXml: $this->containerXml,
                containerMap: $this->containerMap,
                environment: $this->environment,
            );
            // Validate configured paths at startup. A worker may first be called
            // several generations later, so do not reuse this snapshot for analysis.
            $initial = $load();
            $container = new ContainerAnalysisCache($load);
            $registry->registerMethodReturnTypeProvider(new ContainerGetReturnTypeProvider($container));
            // A rebuild can add the first parameter to a previously empty map.
            if (
                $this->containerAutoDiscovery !== false
                || $this->environment
                || $this->containerXml !== null
                || $this->containerMap !== null
            ) {
                $registry->registerMethodReturnTypeProvider(new ParameterReturnTypeProvider($container));
            }
            if ($initial->isXmlLoaded()) {
                $registry->registerMethodCallAnalysisHook(
                    new ContainerGetAccessHook($container, $this->strictUnknownServices()),
                );
            }
        }
        if ($this->http) {
            $registry->registerMethodReturnTypeProvider(new HeaderBagGetReturnTypeProvider());
            $registry->registerMethodReturnTypeProvider(new ParameterBagEnumReturnTypeProvider());
            $registry->registerMethodReturnTypeProvider(new RequestFormatReturnTypeProvider());
            $registry->registerMethodReturnTypeProvider(new RequestPreferredLanguageReturnTypeProvider());
            $registry->registerMethodReturnTypeProvider(new ResponseHeaderBagCookiesReturnTypeProvider());
            $registry->registerMethodReturnTypeProvider(new ControllerAttributesReturnTypeProvider());
        }
        if ($this->console) {
            $registry->registerMethodReturnTypeProvider(new ConsoleHelperReturnTypeProvider());
        }
        if ($this->form) {
            $registry->registerMethodReturnTypeProvider(new FormGetErrorsReturnTypeProvider());
        }
        if ($this->serializer) {
            $registry->registerMethodReturnTypeProvider(new SerializerReturnTypeProvider());
        }
        if ($this->messenger) {
            $registry->registerMethodReturnTypeProvider(new WrappedExceptionsReturnTypeProvider());
        }
        $userClass = $this->security ? $this->resolveUserClass() : null;
        if ($userClass !== null) {
            $registry->registerMethodReturnTypeProvider(new SecurityUserReturnTypeProvider($userClass));
        }
        if ($this->initializers) {
            self::registerClassInitializers($registry);
            $registry->registerIssueFilterHook(new RequiredPropertyIssueFilter());
        }
        if ($this->entryPoints) {
            self::registerEntryPoints($registry);
        }
        if ($this->console) {
            $registry->registerClassLikeAnalysisHook(new ConsoleCommandArgumentsHook());
        }
    }

    private function strictUnknownServices(): bool
    {
        return $this->strictContainerServices
            ?? ($this->environment && ServiceClassMap::strictUnknownServicesFromEnvironment());
    }

    private function resolveUserClass(): ?string
    {
        if ($this->userClass === null) {
            return $this->environment ? SecurityUserReturnTypeProvider::configuredUserClass() : null;
        }

        $normalized = ltrim(trim($this->userClass), '\\');

        return $normalized !== '' ? $normalized : null;
    }

    private static function registerClassInitializers(PluginRegistry $registry): void
    {
        if (
            method_exists(PluginRegistry::class, 'registerClassInitializer')
            && method_exists(PluginRegistry::class, 'registerAttributedClassInitializer')
        ) {
            /** @var callable(string|ClassTarget, string): void $registerClassInitializer */
            $registerClassInitializer = [$registry, 'registerClassInitializer'];
            /** @var callable(string|ClassTarget, string): void $registerAttributedClassInitializer */
            $registerAttributedClassInitializer = [$registry, 'registerAttributedClassInitializer'];

            foreach ([
                ['Symfony\\Bundle\\FrameworkBundle\\Controller\\AbstractController', 'setContainer'],
                ['Symfony\\Component\\Console\\Command\\Command', 'initialize'],
                ['Symfony\\Component\\Validator\\ConstraintValidator', 'initialize'],
                ['Symfony\\Component\\Console\\Helper\\InputAwareHelper', 'setInput'],
            ] as [$class, $method]) {
                $registerClassInitializer($class, $method);
            }
            $registerAttributedClassInitializer(
                ClassTarget::any(),
                'Symfony\\Contracts\\Service\\Attribute\\Required',
            );

            return;
        }

        $registry->registerClassInitializerProvider(new RequiredInitializerProvider());
    }

    private static function registerEntryPoints(PluginRegistry $registry): void
    {
        $anyClass = ClassTarget::any();
        foreach ([
            'Symfony\\Component\\Routing\\Attribute\\Route',
            'Symfony\\Component\\Routing\\Annotation\\Route',
            'Symfony\\Component\\EventDispatcher\\Attribute\\AsEventListener',
            'Symfony\\Component\\Messenger\\Attribute\\AsMessageHandler',
            'Symfony\\Component\\Validator\\Constraints\\Callback',
        ] as $attribute) {
            $registry->registerAttributedEntryPoint($anyClass, $attribute);
        }

        foreach ([
            ['Symfony\\Component\\Console\\Command\\Command', 'configure'],
            ['Symfony\\Component\\Console\\Command\\Command', 'initialize'],
            ['Symfony\\Component\\Console\\Command\\Command', 'interact'],
            ['Symfony\\Component\\Console\\Command\\Command', 'execute'],
            ['Symfony\\Component\\Form\\AbstractType', 'buildForm'],
            ['Symfony\\Component\\Form\\AbstractType', 'buildView'],
            ['Symfony\\Component\\Form\\AbstractType', 'finishView'],
            ['Symfony\\Component\\Form\\AbstractType', 'configureOptions'],
            ['Symfony\\Component\\Validator\\ConstraintValidator', 'initialize'],
            ['Symfony\\Component\\Validator\\ConstraintValidator', 'validate'],
            ['Symfony\\Component\\Security\\Core\\Authorization\\Voter\\Voter', 'supports'],
            ['Symfony\\Component\\Security\\Core\\Authorization\\Voter\\Voter', 'voteOnAttribute'],
            ['Symfony\\Component\\Config\\Definition\\ConfigurationInterface', 'getConfigTreeBuilder'],
            ['Symfony\\Component\\DependencyInjection\\Extension\\ExtensionInterface', 'load'],
            ['Symfony\\Component\\DependencyInjection\\Compiler\\CompilerPassInterface', 'process'],
            ['Symfony\\Component\\EventDispatcher\\EventSubscriberInterface', 'getSubscribedEvents'],
            ['Symfony\\Contracts\\Service\\ServiceSubscriberInterface', 'getSubscribedServices'],
        ] as [$class, $method]) {
            $registry->registerEntryPoint(MethodTarget::exact($class, $method));
        }
    }
}
