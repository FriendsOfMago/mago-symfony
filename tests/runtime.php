<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/fixtures/Support.php';

use Mago\Sdk\Analyzer as Sdk;
use Mago\Sdk\Internal as Internal;
use Mago\Sdk\PHPVersion;
use Mago\Sdk\Span;
use MagoSymfony\Analyzer\Providers\ContainerAnalysisCache;
use MagoSymfony\Analyzer\Providers\ContainerGetReturnTypeProvider;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use SymfonyFixture\ConcreteGreeter;
use SymfonyFixture\Greeter;
use SymfonyFixture\Mailer;

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$container = new Container();
$greeter = new ConcreteGreeter();
$container->set(Greeter::class, $greeter);
$container->set('42', new Mailer());
$container->set('logger', $greeter);
$container->set('Logger', new Mailer());
check($container->get(Greeter::class) === $greeter, 'Class-name service ids can resolve to a concrete implementation');
check($container->get('42') instanceof Mailer, 'Numeric string service ids are valid');
check($container->get('logger') === $greeter && $container->get('Logger') instanceof Mailer, 'Container service ids are case-sensitive');
try {
    $container->get('\\' . Greeter::class);
    throw new RuntimeException('Leading backslash service id must throw ServiceNotFoundException');
} catch (ServiceNotFoundException) {
}
$locator = new ServiceLocator(['shop.greeter' => static fn () => $greeter]);
check($locator->get('shop.greeter') === $greeter, 'ServiceLocator get preserves the service');

foreach ([0, 1, 2, 3, 4] as $behavior) {
    try {
        $service = $container->get('missing', $behavior);
        check($behavior !== ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE && $service === null, 'Only flag 1 throws for a missing service in Container');
    } catch (ServiceNotFoundException) {
        check($behavior === ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, 'Unexpected throwing behavior');
    }
}
try {
    (new ContainerBuilder())->get('missing', ContainerInterface::RUNTIME_EXCEPTION_ON_INVALID_REFERENCE);
    throw new RuntimeException('ContainerBuilder must throw for flag 0');
} catch (ServiceNotFoundException) {
}

$builder = new \Symfony\Component\Config\Definition\Builder\NodeBuilder();
check($builder->end() === null, 'An unparented NodeBuilder ends at null');
check($builder->scalarNode('s')->end() === null, 'A child of an unparented builder has no parent');
require __DIR__ . '/fixtures/ConfigNodes.php';
$nodes = new \SymfonyFixture\ConfigNodes();
check($nodes->nodes() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Every node end returns to its actual parent');
check($nodes->prototypes() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Every prototype end returns to its array');
check(
    (new \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition('upper'))
        ->prototype('INTEGER')->end() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition,
    'Uppercase prototype names remain valid at runtime',
);

require __DIR__ . '/fixtures/CustomNodeBuilderConfig.php';
$customConfig = new \SymfonyFixture\CustomNodeBuilderConfig();
check($customConfig->setNodeClassAndNestedInheritance() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Custom setNodeClass mappings and nested inheritance return root ArrayNodeDefinition');
check($customConfig->customBuilderSubclassPreserved() === 'ok', 'Custom NodeBuilder subclass survives end() and nested children()');
check(
    (new \Symfony\Component\Config\Definition\Builder\NodeBuilder())
        ->setNodeClass('custom', \SymfonyFixture\CustomNodeDefinition::class)
        ->node('a', 'custom')
        ->end() === null,
    'Unparented NodeBuilder with setNodeClass still produces a child whose end() is null',
);

require __DIR__ . '/fixtures/TreeBuilderScopes.php';
require __DIR__ . '/fixtures/TreeBuilderScopesNegative.php';
$scopes = new \SymfonyFixture\TreeBuilderScopes();
$scopes->nestedTreeAssignment();
$scopes->shadowedRoot();
$invalidScopes = new \SymfonyFixture\TreeBuilderScopesNegative();
foreach (['nestedTreeAssignment', 'nestedRootAssignment'] as $method) {
    try {
        $invalidScopes->$method();
        throw new RuntimeException('Scalar roots have no children method');
    } catch (Error $error) {
        check(str_contains($error->getMessage(), 'children'), 'Expected the missing children method');
    }
}

$xmlBuilder = new ContainerBuilder();
$xmlBuilder->setParameter('app.name', 'shop-app');
$xmlBuilder->setParameter('app.debug', true);
$xmlBuilder->setParameter('app.retries', 3);
$xmlBuilder->setParameter('app.ratio', 1.5);
$xmlBuilder->setParameter('app.list', ['alpha', 'beta']);
$xmlBuilder->setParameter('app.map', ['host' => 'localhost', 'port' => 3306]);
$xmlBuilder->register('xml.public.greeter', ConcreteGreeter::class)->setPublic(true);
$xmlBuilder->register('xml.private.greeter', ConcreteGreeter::class)->setPublic(false);
$xmlBuilder->setAlias('xml.alias.step', 'xml.private.greeter');
$xmlBuilder->setAlias('xml.alias.chain', 'xml.alias.step');
$xmlBuilder->register('xml.factory.class', Greeter::class)
    ->setFactory([\SymfonyFixture\GreeterFactory::class, 'create'])
    ->setPublic(true);
$dumper = new \Symfony\Component\DependencyInjection\Dumper\XmlDumper($xmlBuilder);
$dumpedXml = $dumper->dump();
$loaded = \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromXmlString($dumpedXml);
check($loaded->classFor('xml.public.greeter') === ConcreteGreeter::class, 'XmlDumper public service class resolved');
check($loaded->classFor('xml.private.greeter') === ConcreteGreeter::class, 'XmlDumper private service class resolved');
check($loaded->isXmlLoaded() === true, 'XmlDumper map reports XML loaded');
check($loaded->isKnownService('xml.public.greeter') === true && $loaded->isPrivateService('xml.public.greeter') === false, 'XmlDumper public service visibility is public');
check($loaded->isKnownService('xml.private.greeter') === true && $loaded->isPrivateService('xml.private.greeter') === true, 'XmlDumper private service visibility is private');
check($loaded->isKnownService('xml.alias.chain') === true && $loaded->isPrivateService('xml.alias.chain') === true, 'XmlDumper private alias visibility is private');
check($loaded->isKnownService('xml.missing.service') === false && $loaded->isPrivateService('xml.missing.service') === false, 'XmlDumper unknown service is not known or private');
check($loaded->classFor('xml.alias.chain') === ConcreteGreeter::class, 'XmlDumper chained alias resolved');
check($loaded->factoryFor('xml.factory.class') === ['kind' => 'method', 'class' => \SymfonyFixture\GreeterFactory::class, 'method' => 'create'], 'XmlDumper factory resolved');
check($loaded->parameterFor('app.name') === ['kind' => 'string', 'value' => 'shop-app'], 'XmlDumper string parameter resolved');
check($loaded->parameterFor('app.retries') === ['kind' => 'int', 'value' => 3], 'XmlDumper int parameter resolved');
check($loaded->parameterFor('app.debug') === ['kind' => 'bool', 'value' => true], 'XmlDumper bool parameter resolved');

$prefixedOption = new \Symfony\Component\Console\Input\InputOption('--bypass-locking', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE);
check($prefixedOption->getName() === 'bypass-locking', 'InputOption strips leading dashes from option names at runtime');

$headers = new \Symfony\Component\HttpFoundation\HeaderBag(['X-Present' => 'val']);
check($headers->get('X-Present', 'fallback') === 'val', 'HeaderBag::get returns present header value');
check($headers->get('X-Missing', 'fallback') === 'fallback', 'HeaderBag::get returns string default when header is missing');
check($headers->get('X-Missing') === null, 'HeaderBag::get returns null when header is missing and default is null');

$formFactory = \Symfony\Component\Form\Forms::createFormFactory();
$rootForm = $formFactory->createBuilder()->add('child')->getForm();
$rootForm->get('child')->addError(new \Symfony\Component\Form\FormError('child error'));
foreach ($rootForm->getErrors(true, true) as $flatErr) {
    check($flatErr instanceof \Symfony\Component\Form\FormError, 'getErrors(true, true) yields FormError instances');
}
foreach ($rootForm->getErrors(true, false) as $nestedEntry) {
    check($nestedEntry instanceof \Symfony\Component\Form\FormErrorIterator, 'getErrors(true, false) yields nested FormErrorIterator for child errors');
}

$refMethod = new ReflectionMethod(\Symfony\Bundle\FrameworkBundle\Controller\AbstractController::class, 'setContainer');
$requiredAttrs = $refMethod->getAttributes(\Symfony\Contracts\Service\Attribute\Required::class);
check($requiredAttrs !== [], 'AbstractController::setContainer carries #[Required] attribute');

require_once __DIR__ . '/fixtures-xml/SymfonyComponents.php';
$serializer = new \Symfony\Component\Serializer\Serializer(
    [
        new \Symfony\Component\Serializer\Normalizer\ArrayDenormalizer(),
        new \Symfony\Component\Serializer\Normalizer\ObjectNormalizer(),
    ],
    [new \Symfony\Component\Serializer\Encoder\JsonEncoder()],
);
$deserializedEvent = $serializer->deserialize('{"name":"wave5"}', \SymfonyFixtureXml\DomainEvent::class, 'json');
check($deserializedEvent instanceof \SymfonyFixtureXml\DomainEvent && $deserializedEvent->name === 'wave5', 'Serializer::deserialize hydrates DomainEvent');

/** @var class-string<\SymfonyFixtureXml\DomainEvent> $dynamicEventClass */
$dynamicEventClass = \SymfonyFixtureXml\DomainEvent::class;
$deserializedDynamic = $serializer->deserialize('{"name":"dynamic"}', $dynamicEventClass, 'json');
check($deserializedDynamic instanceof \SymfonyFixtureXml\DomainEvent && $deserializedDynamic->name === 'dynamic', 'Serializer::deserialize hydrates class-string<DomainEvent>');
$denormalizedDynamic = $serializer->denormalize(['name' => 'dynamic-denorm'], $dynamicEventClass);
check($denormalizedDynamic instanceof \SymfonyFixtureXml\DomainEvent && $denormalizedDynamic->name === 'dynamic-denorm', 'Denormalizer::denormalize hydrates class-string<DomainEvent>');

$deserializedList = $serializer->deserialize('[{"name":"a"},{"name":"b"}]', \SymfonyFixtureXml\DomainEvent::class . '[]', 'json');
check(
    is_array($deserializedList)
    && count($deserializedList) === 2
    && $deserializedList[0] instanceof \SymfonyFixtureXml\DomainEvent
    && $deserializedList[1] instanceof \SymfonyFixtureXml\DomainEvent
    && $deserializedList[1]->name === 'b',
    'Serializer::deserialize hydrates DomainEvent[] list',
);

$deserializedMap = $serializer->deserialize('{"primary":{"name":"mapped"}}', \SymfonyFixtureXml\DomainEvent::class . '[]', 'json');
check(
    is_array($deserializedMap)
    && isset($deserializedMap['primary'])
    && $deserializedMap['primary'] instanceof \SymfonyFixtureXml\DomainEvent
    && $deserializedMap['primary']->name === 'mapped',
    'Serializer::deserialize preserves string keys for DomainEvent[]',
);

$denormalizedMatrix = $serializer->denormalize(
    ['primary' => ['first' => ['name' => 'nested']]],
    \SymfonyFixtureXml\DomainEvent::class . '[][]',
);
check(
    is_array($denormalizedMatrix)
    && isset($denormalizedMatrix['primary']['first'])
    && $denormalizedMatrix['primary']['first'] instanceof \SymfonyFixtureXml\DomainEvent
    && $denormalizedMatrix['primary']['first']->name === 'nested',
    'Denormalizer::denormalize hydrates nested DomainEvent[][] preserving associative keys',
);

require_once __DIR__ . '/fixtures-security/SecurityUserUsage.php';
$appUser = new \SymfonyFixtureSecurity\AppUser('Ada');
$token = new \Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($appUser, 'main', ['ROLE_USER']);
check($token->getUser() === $appUser, 'UsernamePasswordToken::getUser returns the configured UserInterface implementation');
$tokenStorage = new \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage();
$tokenStorage->setToken($token);
$securityContainer = new Container();
$securityContainer->set('security.token_storage', $tokenStorage);
$securityHelper = new \Symfony\Bundle\SecurityBundle\Security($securityContainer);
check($securityHelper->getUser() === $appUser, 'SecurityBundle Security::getUser returns the configured user from token storage');
$tokenStorage->setToken(null);
check($securityHelper->getUser() === null, 'SecurityBundle Security::getUser returns null when unauthenticated');

$req = new \Symfony\Component\HttpFoundation\Request();
check($req->getRequestFormat() === 'html', 'Request::getRequestFormat default returns string html');
check($req->getRequestFormat('json') === 'json', 'Request::getRequestFormat returns non-null string default');
check($req->getRequestFormat(null) === null, 'Request::getRequestFormat(null) returns null when unset');
check($req->getPreferredFormat() === 'html', 'Request::getPreferredFormat default returns string html');
check($req->getPreferredFormat(null) === null, 'Request::getPreferredFormat(null) returns null when unset');

$respHeaders = new \Symfony\Component\HttpFoundation\ResponseHeaderBag();
$respHeaders->setCookie(\Symfony\Component\HttpFoundation\Cookie::create('sid', 'abc'));
$respHeaders->setCookie(\Symfony\Component\HttpFoundation\Cookie::create('123', 'numeric-name'));
$flatCookies = $respHeaders->getCookies(\Symfony\Component\HttpFoundation\ResponseHeaderBag::COOKIES_FLAT);
check(array_is_list($flatCookies) && count($flatCookies) === 2 && $flatCookies[0] instanceof \Symfony\Component\HttpFoundation\Cookie, 'ResponseHeaderBag::getCookies(COOKIES_FLAT) returns list<Cookie>');
$nestedCookies = $respHeaders->getCookies(\Symfony\Component\HttpFoundation\ResponseHeaderBag::COOKIES_ARRAY);
check(isset($nestedCookies['']['/']['sid']) && $nestedCookies['']['/']['sid'] instanceof \Symfony\Component\HttpFoundation\Cookie, 'ResponseHeaderBag::getCookies(COOKIES_ARRAY) returns domain/path/name nested Cookie map');
check(array_key_exists(123, $nestedCookies['']['/']) && $nestedCookies['']['/'][123] instanceof \Symfony\Component\HttpFoundation\Cookie, 'ResponseHeaderBag::getCookies(COOKIES_ARRAY) converts numeric string cookie names to int keys');

$consoleApp = new \Symfony\Component\Console\Application();
$defaultHelpers = $consoleApp->getHelperSet();
check($defaultHelpers->get('question') instanceof \Symfony\Component\Console\Helper\QuestionHelper, 'HelperSet::get(question) returns QuestionHelper');
check($defaultHelpers->get('formatter') instanceof \Symfony\Component\Console\Helper\FormatterHelper, 'HelperSet::get(formatter) returns FormatterHelper');
check($defaultHelpers->get('debug_formatter') instanceof \Symfony\Component\Console\Helper\DebugFormatterHelper, 'HelperSet::get(debug_formatter) returns DebugFormatterHelper');
check($defaultHelpers->get('process') instanceof \Symfony\Component\Console\Helper\ProcessHelper, 'HelperSet::get(process) returns ProcessHelper');

foreach ([
    static fn () => new \Symfony\Component\Console\Input\InputArgument('a', \Symfony\Component\Console\Input\InputArgument::REQUIRED, '', 'oops'),
    static fn () => new \Symfony\Component\Console\Input\InputArgument('a', \Symfony\Component\Console\Input\InputArgument::OPTIONAL | \Symfony\Component\Console\Input\InputArgument::IS_ARRAY, '', 'bad'),
    static fn () => new \Symfony\Component\Console\Input\InputOption('o', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, '', false),
    static fn () => new \Symfony\Component\Console\Input\InputOption('o', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE | \Symfony\Component\Console\Input\InputOption::VALUE_IS_ARRAY),
    static fn () => new \Symfony\Component\Console\Input\InputOption('o', null, \Symfony\Component\Console\Input\InputOption::VALUE_NEGATABLE | \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED),
    static fn () => new \Symfony\Component\Console\Input\InputOption('o', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED | \Symfony\Component\Console\Input\InputOption::VALUE_IS_ARRAY, '', 'bad'),
] as $idx => $invalidDefFactory) {
    try {
        $invalidDefFactory();
        throw new RuntimeException("Invalid console definition #{$idx} must throw at runtime");
    } catch (\Symfony\Component\Console\Exception\ExceptionInterface) {
    }
}

require_once __DIR__ . '/fixtures-xml/Wave6ValidatorInitializer.php';
$validatorInstance = new \SymfonyFixtureXml\Wave6ConstraintValidator();
$validatorContext = new \Symfony\Component\Validator\Context\ExecutionContext(
    \Symfony\Component\Validator\Validation::createValidator(),
    null,
    new class implements \Symfony\Contracts\Translation\TranslatorInterface {
        public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
        {
            return $id;
        }

        public function getLocale(): string
        {
            return 'en';
        }
    },
);
$validatorInstance->initialize($validatorContext);
$validatorInstance->validate('', new \SymfonyFixtureXml\Wave6NonBlankConstraint());
check(count($validatorContext->getViolations()) === 1, 'ConstraintValidator::initialize wires ExecutionContextInterface before validate()');

$inputHelper = new \SymfonyFixtureXml\Wave6InputAwareHelper();
$arrayInput = new \Symfony\Component\Console\Input\ArrayInput([]);
$arrayInput->setInteractive(false);
$inputHelper->setInput($arrayInput);
check($inputHelper->rawInput() === $arrayInput, 'InputAwareHelper::setInput wires InputInterface before use');

require_once __DIR__ . '/fixtures-xml/Wave6Contracts.php';
$langReq = new \Symfony\Component\HttpFoundation\Request();
check($langReq->getPreferredLanguage(['en', 'de']) === 'en', 'Request::getPreferredLanguage returns first locale string for non-empty list');
check($langReq->getPreferredLanguage([0 => 'en', 'fallback' => 'de']) === 'en', 'Request::getPreferredLanguage returns key 0 locale for mixed keyed array');
// HttpFoundation 7.4.26 started reindexing locales before selecting the fallback.
$httpFoundation = \Composer\InstalledVersions::getVersion('symfony/http-foundation');
$unkeyedFallback = version_compare($httpFoundation, '7.4.26', '>=') ? 'en' : null;
check(@$langReq->getPreferredLanguage([1 => 'en', 'fallback' => 'de']) === $unkeyedFallback, 'Request::getPreferredLanguage fallback when key 0 is missing');
check($langReq->getPreferredLanguage([]) === null, 'Request::getPreferredLanguage returns null for empty list without Accept-Language');
check(@$langReq->getPreferredLanguage(['a' => 'en', 'b' => 'de']) === $unkeyedFallback, 'Request::getPreferredLanguage fallback for associative locales');

$enumBag = new \Symfony\Component\HttpFoundation\ParameterBag();
check($enumBag->getEnum('status', \SymfonyFixtureXml\Wave6Status::class, \SymfonyFixtureXml\Wave6Status::Draft) === \SymfonyFixtureXml\Wave6Status::Draft, 'ParameterBag::getEnum returns non-null default when missing');
$enumBag->set('status', 'published');
check($enumBag->getEnum('status', \SymfonyFixtureXml\Wave6Status::class, \SymfonyFixtureXml\Wave6Status::Draft) === \SymfonyFixtureXml\Wave6Status::Published, 'ParameterBag::getEnum hydrates backed enum when present');
$enumInput = new \Symfony\Component\HttpFoundation\InputBag();
check($enumInput->getEnum('status', \SymfonyFixtureXml\Wave6Status::class, \SymfonyFixtureXml\Wave6Status::Published) === \SymfonyFixtureXml\Wave6Status::Published, 'InputBag::getEnum returns non-null default when missing');

$attrController = new class {
    #[\SymfonyFixtureXml\Wave6MarkerAttribute('alpha')]
    public function handle(): void {}
};
$dummyKernel = new class implements \Symfony\Component\HttpKernel\HttpKernelInterface {
    public function handle(\Symfony\Component\HttpFoundation\Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): \Symfony\Component\HttpFoundation\Response
    {
        return new \Symfony\Component\HttpFoundation\Response();
    }
};
$ctrlEvent = new \Symfony\Component\HttpKernel\Event\ControllerEvent(
    $dummyKernel,
    [$attrController, 'handle'],
    new \Symfony\Component\HttpFoundation\Request(),
    \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST,
);
$attrs = $ctrlEvent->getAttributes(\SymfonyFixtureXml\Wave6MarkerAttribute::class);
check(array_is_list($attrs) && count($attrs) === 1 && $attrs[0] instanceof \SymfonyFixtureXml\Wave6MarkerAttribute && $attrs[0]->describe() === 'alpha', 'ControllerEvent::getAttributes returns list<T> for concrete attribute class');
$ctrlArgsEvent = new \Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent(
    $dummyKernel,
    $ctrlEvent,
    [],
    new \Symfony\Component\HttpFoundation\Request(),
    \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST,
);
$argAttrs = $ctrlArgsEvent->getAttributes(\SymfonyFixtureXml\Wave6MarkerAttribute::class);
check(array_is_list($argAttrs) && count($argAttrs) === 1 && $argAttrs[0] instanceof \SymfonyFixtureXml\Wave6MarkerAttribute, 'ControllerArgumentsEvent::getAttributes returns list<T> for concrete attribute class');

$domainEx = new \SymfonyFixtureXml\Wave6DomainException('boom');
$otherEx = new \LogicException('other');
$failedEx = new \Symfony\Component\Messenger\Exception\HandlerFailedException(
    new \Symfony\Component\Messenger\Envelope(new \stdClass()),
    ['handler.a' => $domainEx, 'handler.b' => $otherEx],
);
$filteredEx = $failedEx->getWrappedExceptions(\SymfonyFixtureXml\Wave6DomainException::class);
check(count($filteredEx) === 1 && isset($filteredEx['handler.a']) && $filteredEx['handler.a'] === $domainEx, 'HandlerFailedException::getWrappedExceptions preserves string handler keys and filters by class');

check(
    (new \Symfony\Component\Config\Definition\Builder\TreeBuilder('scalar_root', 'scalar'))->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition,
    'TreeBuilder with scalar root returns ScalarNodeDefinition',
);
check(
    (new \Symfony\Component\Config\Definition\Builder\TreeBuilder('enum_root', 'enum'))->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\EnumNodeDefinition,
    'TreeBuilder with enum root returns EnumNodeDefinition',
);
check(
    (new \Symfony\Component\Config\Definition\Builder\TreeBuilder('int_root', 'integer'))->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\IntegerNodeDefinition,
    'TreeBuilder with integer root returns IntegerNodeDefinition',
);

$optionOnlyDef = new \Symfony\Component\Console\Input\InputDefinition([
    new \Symfony\Component\Console\Input\InputOption('dry-run', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE),
]);
$optionOnlyInput = new \Symfony\Component\Console\Input\ArrayInput([], $optionOnlyDef);
try {
    $optionOnlyInput->getArgument('undeclared_arg');
    throw new RuntimeException('Option-only InputDefinition must reject undeclared argument');
} catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
}

$argOnlyDef = new \Symfony\Component\Console\Input\InputDefinition([
    new \Symfony\Component\Console\Input\InputArgument('target', \Symfony\Component\Console\Input\InputArgument::REQUIRED),
]);
$argOnlyInput = new \Symfony\Component\Console\Input\ArrayInput(['target' => 'x'], $argOnlyDef);
try {
    $argOnlyInput->getOption('undeclared-opt');
    throw new RuntimeException('Argument-only InputDefinition must reject undeclared option');
} catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
}

require_once __DIR__ . '/fixtures-xml/ConsoleCommandNegative.php';

$bufferedOut = new \Symfony\Component\Console\Output\BufferedOutput();
$transitiveCmd = new \SymfonyFixtureXml\TransitiveConstructorConfiguredCommand();
check(
    $transitiveCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['ctor_arg' => 'ok']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Transitive constructor helper argument succeeds at runtime',
);

$childCustomParentCmd = new \SymfonyFixtureXml\ChildOfCustomParentConstructorCommand();
check(
    $childCustomParentCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['parent_arg' => 'p', 'child_arg' => 'c']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Custom parent constructor argument and child configure argument succeed at runtime',
);

check(
    (new \SymfonyFixtureXml\TraitSafeMethodOverrideCommand())->run(new \Symfony\Component\Console\Input\ArrayInput(['known' => 'k', 'trait_arg' => 't']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Trait-overridden setDescription adding constructor argument succeeds at runtime',
);
check(
    (new \SymfonyFixtureXml\AnonymousClassCtorArgCommand())->run(new \Symfony\Component\Console\Input\ArrayInput(['known' => 'k', 'anon_ctor_arg' => 'a']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Anonymous-class constructor argument adding command argument succeeds at runtime',
);
check(
    (new \SymfonyFixtureXml\ObjectStaticHelperCommand())->run(new \Symfony\Component\Console\Input\ArrayInput(['known' => 'k', 'obj_static_arg' => 'o']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Object-syntax static helper adding constructor argument succeeds at runtime',
);
check(
    (new \SymfonyFixtureXml\FirstClassCallableHelperCommand())->run(new \Symfony\Component\Console\Input\ArrayInput(['known' => 'k', 'fcc_arg' => 'f']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'First-class callable helper adding constructor argument succeeds at runtime',
);

foreach ([
    'unrelated helper' => new \SymfonyFixtureXml\UnrelatedConstructorHelperCommand(),
    'final protected helper' => new \SymfonyFixtureXml\FinalProtectedHelperCommand(),
    'parent-only constructor' => new \SymfonyFixtureXml\ParentOnlyConstructorInvalidCommand(),
    'cyclic helper' => new \SymfonyFixtureXml\CyclicConstructorHelperCommand(),
    'nested anonymous class' => new \SymfonyFixtureXml\NestedAnonymousClassConstructorCommand(),
] as $label => $invalidCtorCmd) {
    try {
        $invalidCtorCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['known' => 'ok']), $bufferedOut);
        throw new RuntimeException("Command with {$label} must reject undeclared argument");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}

$dashedApp = new \Symfony\Component\Console\Application();
$dashedApp->setAutoExit(false);
$dashedCmd = new class extends \Symfony\Component\Console\Command\Command {
    public function __construct()
    {
        parent::__construct('runtime:dashed');
    }

    protected function configure(): void
    {
        $this
            ->addArgument('target', \Symfony\Component\Console\Input\InputArgument::REQUIRED)
            ->addOption('--known', 'k', \Symfony\Component\Console\Input\InputOption::VALUE_NONE);
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        check($input->getOption('known') === true, 'Plain option lookup succeeds for --known declaration');
        check($input->getOption('verbose') === false, 'Plain built-in verbose option lookup succeeds');
        check($input->getArgument('target') === 't1', 'Plain argument lookup succeeds');

        foreach (['--known', '-known', '-k', 'k', '--verbose', '-v', 'unknown_plain'] as $invalidOption) {
            try {
                $input->getOption($invalidOption);
                throw new RuntimeException("Dashed or undeclared option lookup {$invalidOption} must throw");
            } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
            }
        }

        try {
            $input->getArgument('--target');
            throw new RuntimeException('Dashed argument lookup --target must throw');
        } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
        }

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }
};
$dashedApp->add($dashedCmd);
check(
    $dashedApp->run(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'runtime:dashed', 'target' => 't1', '--known' => true]), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Console option lookup runtime assertions pass under Application',
);

$setDefDashedCmd = new \SymfonyFixtureXml\SetDefinitionDashedOptionLookupCommand();
try {
    $setDefDashedCmd->run(new \Symfony\Component\Console\Input\ArrayInput(['--known' => true]), $bufferedOut);
    throw new RuntimeException('setDefinition dashed option lookup --known must throw at runtime');
} catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
}

foreach ([-1, 0, 8] as $badArgMode) {
    try {
        new \Symfony\Component\Console\Input\InputArgument('bad', $badArgMode);
        throw new RuntimeException("Argument mode {$badArgMode} must throw InvalidArgumentException");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}
foreach ([1, 2, 3, 4, 5, 6, 7] as $okArgMode) {
    $arg = new \Symfony\Component\Console\Input\InputArgument('ok', $okArgMode);
    check($arg->getName() === 'ok', "Argument mode {$okArgMode} is accepted at runtime");
}

foreach ([-1, 0, 8, 9, 18, 20, 24, 32] as $badOptMode) {
    try {
        new \Symfony\Component\Console\Input\InputOption('bad', null, $badOptMode);
        throw new RuntimeException("Option mode {$badOptMode} must throw InvalidArgumentException");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}
foreach ([1, 2, 4, 10, 12, 16] as $okOptMode) {
    $opt = new \Symfony\Component\Console\Input\InputOption('ok', null, $okOptMode);
    check($opt->getName() === 'ok', "Option mode {$okOptMode} is accepted at runtime");
}

$singleDashOpt = new \Symfony\Component\Console\Input\InputOption('-dash', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE);
check($singleDashOpt->getName() === '-dash', 'Single-dash option name stays literal at runtime');
$tripleDashOpt = new \Symfony\Component\Console\Input\InputOption('---triple', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE);
check($tripleDashOpt->getName() === '-triple', 'Triple-dash option strips only one leading double-dash');
foreach (['', '--'] as $emptyOptName) {
    try {
        new \Symfony\Component\Console\Input\InputOption($emptyOptName);
        throw new RuntimeException("Empty option name {$emptyOptName} must throw");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}

$singleDashApp = new \Symfony\Component\Console\Application();
$singleDashApp->setAutoExit(false);
$singleDashCmd = new class extends \Symfony\Component\Console\Command\Command {
    public function __construct()
    {
        parent::__construct('runtime:single-dash');
    }

    protected function configure(): void
    {
        $this
            ->addOption('-dash', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE)
            ->addOption('---triple', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE)
            ->addOption('--known', 'k', \Symfony\Component\Console\Input\InputOption::VALUE_NONE)
            ->addOption('color', null, \Symfony\Component\Console\Input\InputOption::VALUE_NEGATABLE);
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        check($input->getOption('-dash') === false, 'Exact single-dash lookup succeeds at runtime');
        check($input->getOption('-triple') === false, 'Triple-dash normalized to single-dash succeeds at runtime');
        check($input->getOption('known') === false, 'Double-dash normalized option succeeds at runtime');
        check($input->getOption('no-color') === null, 'Negated form of VALUE_NEGATABLE option succeeds at runtime');
        check($input->hasOption('-dash') === true, 'hasOption(-dash) returns true');
        check($input->hasOption('dash') === false, 'hasOption(dash) returns false without throwing');
        check($input->hasOption('--known') === false, 'hasOption(--known) returns false without throwing');
        check($input->hasOption('known') === true, 'hasOption(known) returns true');
        check($input->hasOption('unknown') === false, 'hasOption(unknown) returns false without throwing');
        check($input->hasOption('') === false, 'hasOption("") returns false without throwing');

        foreach (['dash', 'triple', '---triple', '--known', '', '--'] as $missingOpt) {
            try {
                $input->getOption($missingOpt);
                throw new RuntimeException("Option lookup {$missingOpt} must throw at runtime");
            } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
            }
        }

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }
};
$singleDashApp->add($singleDashCmd);
check(
    $singleDashApp->run(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'runtime:single-dash']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Single-dash declaration and exact lookup runtime contract passes',
);

$hasSilentOption = defined(\Symfony\Component\Console\Output\OutputInterface::class . '::VERBOSITY_SILENT');
$plainDefaultsApp = new \Symfony\Component\Console\Application();
$plainDefaultsApp->setAutoExit(false);
$plainDefaultsCmd = new class($hasSilentOption) extends \Symfony\Component\Console\Command\Command {
    public function __construct(private readonly bool $expectSilent)
    {
        parent::__construct('runtime:plain-defaults');
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        foreach (['help', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction'] as $baseOpt) {
            check($input->hasOption($baseOpt) === true, "Plain Application defines {$baseOpt}");
            $input->getOption($baseOpt);
        }
        foreach (['env', 'no-debug', 'profile'] as $fwOpt) {
            try {
                $input->getOption($fwOpt);
                throw new RuntimeException("Plain Application must not define {$fwOpt}");
            } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
            }
        }
        if ($this->expectSilent) {
            check($input->getOption('silent') === false, 'Symfony 7.2+ Application defines silent');
        } else {
            try {
                $input->getOption('silent');
                throw new RuntimeException('Symfony 6.4 Application must not define silent');
            } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
            }
        }

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }
};
$plainDefaultsApp->add($plainDefaultsCmd);
check(
    $plainDefaultsApp->run(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'runtime:plain-defaults']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Plain Application default option runtime contract passes',
);

$localSilentApp = new \Symfony\Component\Console\Application();
$localSilentApp->setAutoExit(false);
$localSilentCmd = new class extends \Symfony\Component\Console\Command\Command {
    public function __construct()
    {
        parent::__construct('runtime:local-silent');
    }

    protected function configure(): void
    {
        $this->addOption('silent', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE);
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        check($input->getOption('silent') === false, 'Command-local silent option is always readable');

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }
};
$localSilentApp->add($localSilentCmd);
check(
    $localSilentApp->run(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'runtime:local-silent']), $bufferedOut) === \Symfony\Component\Console\Command\Command::SUCCESS,
    'Command-local silent option runtime contract passes',
);

$stubKernel = new class implements \Symfony\Component\HttpKernel\KernelInterface {
    public function registerBundles(): iterable { return []; }
    public function registerContainerConfiguration(\Symfony\Component\Config\Loader\LoaderInterface $loader): void {}
    public function boot(): void {}
    public function shutdown(): void {}
    public function getBundles(): array { return []; }
    public function getBundle(string $name): \Symfony\Component\HttpKernel\Bundle\BundleInterface { throw new RuntimeException('unused'); }
    public function locateResource(string $name): string { return ''; }
    public function getEnvironment(): string { return 'test'; }
    public function isDebug(): bool { return false; }
    public function getProjectDir(): string { return __DIR__; }
    public function getContainer(): \Symfony\Component\DependencyInjection\ContainerInterface { return new Container(); }
    public function getStartTime(): float { return 0.0; }
    public function getCacheDir(): string { return sys_get_temp_dir(); }
    public function getBuildDir(): string { return sys_get_temp_dir(); }
    public function getLogDir(): string { return sys_get_temp_dir(); }
    public function getCharset(): string { return 'UTF-8'; }
    public function handle(\Symfony\Component\HttpFoundation\Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): \Symfony\Component\HttpFoundation\Response { return new \Symfony\Component\HttpFoundation\Response(); }
};
$fwApp = new \Symfony\Bundle\FrameworkBundle\Console\Application($stubKernel);
$fwDef = $fwApp->getDefinition();
check($fwDef->hasOption('env') && $fwDef->hasOption('no-debug') && $fwDef->hasOption('profile'), 'FrameworkBundle Application defines env, no-debug, and profile');
check($fwDef->hasOption('silent') === $hasSilentOption, 'FrameworkBundle Application silent option matches Console version');

require_once __DIR__ . '/fixtures/TreeBuilderReturnPaths.php';
require_once __DIR__ . '/fixtures/TreeBuilderReturnPathsNegative.php';
check((new \SymfonyFixture\StraightLineArrayConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Straight-line TreeBuilder returns array root');
check((new \SymfonyFixture\BothBranchesArrayConfig(true))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Both-branches true returns array root');
check((new \SymfonyFixture\BothBranchesArrayConfig(false))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Both-branches false returns array root');
check((new \SymfonyFixture\ConditionalScalarToArrayConfig(true))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Conditional scalar-to-array true branch returns array root');
check((new \SymfonyFixture\ConditionalScalarToArrayConfig(false))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Conditional scalar-to-array false branch returns scalar root');
check((new \SymfonyFixture\LoopConditionalRebindConfig([]))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Zero-iteration loop returns scalar root');
check((new \SymfonyFixture\LoopConditionalRebindConfig(['x']))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'One-iteration loop returns array root');
check((new \SymfonyFixture\TryCatchIncompleteRebindConfig(true))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Try-catch throwing branch returns scalar root');
check((new \SymfonyFixture\TryCatchIncompleteRebindConfig(false))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Try-catch normal branch returns array root');
check((new \SymfonyFixture\TryNestedIfThrowConfig(true))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Try nested if throw branch returns scalar root');
check((new \SymfonyFixture\TryNestedIfReturnFinallyConfig(true))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Try nested if return finally returns scalar root');
check((new \SymfonyFixture\TryBareBlockThrowConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Try bare block throw returns scalar root');
check((new \SymfonyFixture\TwoHopWhileLoopConfig(2))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Two-hop while loop returns scalar root after two iterations');
check((new \SymfonyFixture\TwoHopForLoopConfig(2))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Two-hop for loop returns scalar root after two iterations');
check((new \SymfonyFixture\UnpackedArgsTreeBuilderConfig(['root', 'scalar']))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Unpacked TreeBuilder args can return scalar root');
check((new \SymfonyFixture\NestedAssignmentInCallArgConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Nested assignment in call argument returns scalar root');
check((new \SymfonyFixture\DestructuringInIfConditionConfig(1))->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Destructuring in if condition returns scalar root');
check((new \SymfonyFixture\ReferenceAliasRebindConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Reference alias rebinding returns scalar root');
check((new \SymfonyFixture\ClosureUseByRefRebindConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition, 'Closure use-by-reference rebinding returns scalar root');
check((new \SymfonyFixture\GroupUseArrayConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Group use TreeBuilder returns array root');
check((new \SymfonyFixture\ArrowDefaultWithDoubleArrowArrayConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Arrow function with double arrow default does not mutate outer TreeBuilder');
check((new \SymfonyFixture\AnonymousClassPropertyArrayConfig())->getConfigTreeBuilder()->getRootNode() instanceof \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition, 'Anonymous class property does not mutate outer TreeBuilder');

$extractOptsMethod = new ReflectionMethod(\MagoSymfony\Analyzer\Providers\ConsoleCommandArgumentsHook::class, 'extractOptionsFromClassFile');
$tmpRefAppFile = sys_get_temp_dir() . '/mago-symfony-ref-app-' . getmypid() . '.php';
file_put_contents(
    $tmpRefAppFile,
    "<?php\nclass RefApp {\n    protected function &getDefaultInputDefinition() {\n        \$def = new InputDefinition([new InputOption('ref-flag', null, InputOption::VALUE_NONE)]);\n        return \$def;\n    }\n}\n",
);
try {
    $refOpts = $extractOptsMethod->invoke(
        new \MagoSymfony\Analyzer\Providers\ConsoleCommandArgumentsHook(),
        $tmpRefAppFile,
        __FILE__,
        ['getdefaultinputdefinition'],
    );
    check($refOpts === ['ref-flag' => true], 'By-reference getDefaultInputDefinition() extracts InputOption on PHP 8.1+');
} finally {
    @unlink($tmpRefAppFile);
}

$closureFallbackMethod = new ReflectionMethod(\MagoSymfony\Analyzer\Providers\TreeBuilderReturnIssueFilter::class, 'isProvenUnparameterizedClosureReturn');
$tbFilter = new \MagoSymfony\Analyzer\Providers\TreeBuilderReturnIssueFilter();
$unparamClosureCode = "<?php\nuse Symfony\\Component\\Config\\Definition\\Builder\\ScalarNodeDefinition;\nuse Symfony\\Component\\Config\\Definition\\Builder\\TreeBuilder;\n\$fn = static fn (): ScalarNodeDefinition => (new TreeBuilder('s', 'scalar'))->getRootNode();\n";
$unparamOffset = strpos($unparamClosureCode, '(new TreeBuilder');
check(
    $unparamOffset !== false && $closureFallbackMethod->invoke($tbFilter, $unparamClosureCode, $unparamOffset, 'symfony\\component\\config\\definition\\builder\\scalarnodedefinition') === true,
    'Closure fallback accepts unparameterized arrow function return',
);
$paramClosureCode = "<?php\nuse Symfony\\Component\\Config\\Definition\\Builder\\ArrayNodeDefinition;\nuse Symfony\\Component\\Config\\Definition\\Builder\\TreeBuilder;\n\$fn = /** @return ArrayNodeDefinition<null> */ static function (): ArrayNodeDefinition { return (new TreeBuilder('a'))->getRootNode(); };\n";
$paramOffset = strpos($paramClosureCode, 'return');
check(
    $paramOffset !== false && $closureFallbackMethod->invoke($tbFilter, $paramClosureCode, $paramOffset, 'symfony\\component\\config\\definition\\builder\\arraynodedefinition') === false,
    'Closure fallback rejects explicitly parameterized @return ArrayNodeDefinition<null>',
);
$returnInlineParamCode = "<?php\nuse Symfony\\Component\\Config\\Definition\\Builder\\ArrayNodeDefinition;\nuse Symfony\\Component\\Config\\Definition\\Builder\\TreeBuilder;\nfunction makeClosure(): \\Closure {\n    return /** @return ArrayNodeDefinition<null> */ static function (): ArrayNodeDefinition { return (new TreeBuilder('a'))->getRootNode(); };\n}\n";
$returnInlineOffset = strrpos($returnInlineParamCode, 'return');
check(
    $returnInlineOffset !== false && $closureFallbackMethod->invoke($tbFilter, $returnInlineParamCode, $returnInlineOffset, 'symfony\\component\\config\\definition\\builder\\arraynodedefinition') === false,
    'Closure fallback rejects inline docblock after return keyword',
);
$docBeforeReturnParamCode = "<?php\nuse Symfony\\Component\\Config\\Definition\\Builder\\ArrayNodeDefinition;\nuse Symfony\\Component\\Config\\Definition\\Builder\\TreeBuilder;\nfunction makeClosure2(): \\Closure {\n    /** @return ArrayNodeDefinition<null> */\n    return static function (): ArrayNodeDefinition { return (new TreeBuilder('a'))->getRootNode(); };\n}\n";
$docBeforeReturnOffset = strrpos($docBeforeReturnParamCode, 'return');
check(
    $docBeforeReturnOffset !== false && $closureFallbackMethod->invoke($tbFilter, $docBeforeReturnParamCode, $docBeforeReturnOffset, 'symfony\\component\\config\\definition\\builder\\arraynodedefinition') === false,
    'Closure fallback rejects docblock immediately preceding return keyword',
);

$parseIntMethod = new ReflectionMethod(\MagoSymfony\Analyzer\Providers\ConsoleCommandDefinition::class, 'parseIntegerLiteral');
check($parseIntMethod->invoke(null, '010') === 8, 'Legacy octal literal 010 parses as 8');
check($parseIntMethod->invoke(null, '040') === 32, 'Legacy octal literal 040 parses as 32');
check($parseIntMethod->invoke(null, '0o10') === 8, 'PHP 8.1 octal literal 0o10 parses as 8');
check($parseIntMethod->invoke(null, '0O40') === 32, 'PHP 8.1 octal literal 0O40 parses as 32');
check($parseIntMethod->invoke(null, '08') === null, 'Invalid legacy octal literal 08 returns null');

foreach (['', '--', '0', '--0'] as $invalidOptName) {
    try {
        new \Symfony\Component\Console\Input\InputOption($invalidOptName);
        throw new RuntimeException("Invalid option name {$invalidOptName} must throw at runtime");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}

foreach (['-', '--', '-|-', ['-']] as $idx => $invalidShortcut) {
    try {
        new \Symfony\Component\Console\Input\InputOption('ok', $invalidShortcut);
        throw new RuntimeException("Invalid shortcut #{$idx} must throw at runtime");
    } catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
    }
}
check((new \Symfony\Component\Console\Input\InputOption('ok', ''))->getShortcut() === null, 'Empty string shortcut normalizes to null');
check((new \Symfony\Component\Console\Input\InputOption('ok', []))->getShortcut() === null, 'Empty array shortcut normalizes to null');

foreach ([
    static fn () => new \Symfony\Component\Console\Input\InputOption('ok', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, '', null, ['a']),
    static fn () => new \Symfony\Component\Console\Input\InputOption('ok', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, '', null, static fn (): array => ['a']),
    static fn () => new \Symfony\Component\Console\Input\InputOption('ok', null, \Symfony\Component\Console\Input\InputOption::VALUE_NEGATABLE, '', null, ['a']),
] as $idx => $invalidSuggestedFactory) {
    try {
        $invalidSuggestedFactory();
        throw new RuntimeException("Invalid suggestedValues #{$idx} must throw LogicException at runtime");
    } catch (\Symfony\Component\Console\Exception\LogicException) {
    }
}
check((new \Symfony\Component\Console\Input\InputOption('ok', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, '', null, []))->getName() === 'ok', 'Empty suggestedValues is valid with VALUE_NONE');
check((new \Symfony\Component\Console\Input\InputOption('ok', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED, '', null, ['a']))->getName() === 'ok', 'Non-empty suggestedValues is valid with VALUE_REQUIRED');

try {
    (new \Symfony\Component\Console\Input\ArrayInput([], new \Symfony\Component\Console\Input\InputDefinition([new \Symfony\Component\Console\Input\InputArgument('known')])))->getArgument('');
    throw new RuntimeException('Empty getArgument("") must throw at runtime');
} catch (\Symfony\Component\Console\Exception\InvalidArgumentException) {
}

$replaceDefCmd = new class extends \Symfony\Component\Console\Command\Command {
    protected function configure(): void
    {
        $this
            ->addArgument('replaced_arg', \Symfony\Component\Console\Input\InputArgument::OPTIONAL)
            ->addOption('replaced_opt', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE)
            ->setDefinition(new \Symfony\Component\Console\Input\InputDefinition([
                new \Symfony\Component\Console\Input\InputArgument('kept_arg', \Symfony\Component\Console\Input\InputArgument::OPTIONAL),
                new \Symfony\Component\Console\Input\InputOption('kept_opt', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE),
            ]));
    }
};
check(
    !$replaceDefCmd->getDefinition()->hasArgument('replaced_arg')
    && !$replaceDefCmd->getDefinition()->hasOption('replaced_opt')
    && $replaceDefCmd->getDefinition()->hasArgument('kept_arg')
    && $replaceDefCmd->getDefinition()->hasOption('kept_opt'),
    'Command::setDefinition(new InputDefinition(...)) replaces earlier addArgument/addOption definitions',
);

$validRequiredService = new class {
    #[\Symfony\Contracts\Service\Attribute\Required]
    public \stdClass $dep;

    #[\Symfony\Contracts\Service\Attribute\Required]
    #[\Symfony\Component\DependencyInjection\Attribute\Autowire(value: 'ok')]
    public string $label;

    public bool $wired = false;

    #[\Symfony\Contracts\Service\Attribute\Required]
    public function wire(\stdClass $dep): void
    {
        $this->dep = $dep;
        $this->wired = true;
    }
};
$validDiBuilder = new ContainerBuilder();
$validDiBuilder->register(\stdClass::class, \stdClass::class);
$validDiBuilder->register('test.valid_required', $validRequiredService::class)->setAutowired(true)->setPublic(true);
$validDiBuilder->compile();
$wiredInstance = $validDiBuilder->get('test.valid_required');
check($wiredInstance instanceof $validRequiredService && $wiredInstance->wired && $wiredInstance->label === 'ok', 'Public #[Required] method, class property, and #[Autowire] scalar property compile cleanly');

$privateRequiredMethodService = new class {
    #[\Symfony\Contracts\Service\Attribute\Required]
    private function wire(\stdClass $dep): void
    {
        unset($dep);
    }
};
try {
    $privDiBuilder = new ContainerBuilder();
    $privDiBuilder->register(\stdClass::class, \stdClass::class);
    $privDiBuilder->register('test.private_required', $privateRequiredMethodService::class)->setAutowired(true)->setPublic(true);
    $privDiBuilder->compile();
    throw new RuntimeException('Private #[Required] method must throw on ContainerBuilder::compile()');
} catch (\Symfony\Component\DependencyInjection\Exception\RuntimeException) {
}

$bareScalarRequiredPropService = new class {
    #[\Symfony\Contracts\Service\Attribute\Required]
    public string $bare;
};
try {
    $scalarDiBuilder = new ContainerBuilder();
    $scalarDiBuilder->register('test.bare_scalar_required', $bareScalarRequiredPropService::class)->setAutowired(true)->setPublic(true);
    $scalarDiBuilder->compile();
    throw new RuntimeException('Bare scalar #[Required] property without #[Autowire*] must throw on ContainerBuilder::compile()');
} catch (\Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException) {
}

$extension = \MagoSymfony\SymfonyExtension::create();
check(
    $extension->identifier === 'friendsofmago/mago-symfony',
    'SymfonyExtension::create() uses friendsofmago/mago-symfony identifier',
);

$defaultPlugins = \MagoSymfony\SymfonyExtension::plugins();
check(
    count($defaultPlugins) === 2
    && $defaultPlugins[0]->getDefinition()->identifier === 'symfony'
    && $defaultPlugins[1]->getDefinition()->identifier === 'symfony-tree-builder-root',
    'SymfonyExtension::plugins() returns both Symfony and TreeBuilder plugins by default',
);
$coreOnlyPlugins = \MagoSymfony\SymfonyExtension::plugins(treeBuilder: false, containerAutoDiscovery: false);
check(
    count($coreOnlyPlugins) === 1
    && $coreOnlyPlugins[0]->getDefinition()->identifier === 'symfony',
    'SymfonyExtension::plugins(treeBuilder: false) omits TreeBuilderRootTypePlugin',
);

$explicitMap = \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromOptions(
    autoDiscovery: false,
    containerMap: __DIR__ . '/container-map.json',
);
check($explicitMap->classFor('shop.greeter') === Greeter::class, 'ServiceClassMap::fromOptions loads explicit containerMap with autoDiscovery disabled');

// Model multiple requests in one worker. Each request has a new Codebase,
// while all requests from one analysis share the same metadata cache.
$providerContext = static function (
    Internal\Analyzer\MetadataCache $cache,
    string $method,
    ?string $id = null,
    bool $nullable = false,
): Sdk\ReturnTypeProviderContext {
    $host = new Internal\HostClient(new Internal\Protocol\FrameCodec(), new Internal\Io\ResourceWriter(fopen('php://memory', 'w+')));
    $token = new Internal\SignalCancellationToken();
    $span = new Span(0, 1);
    $arguments = [];
    if ($id !== null) {
        $arguments[] = new Sdk\Argument(null, false, false, $span, "'{$id}'", Sdk\Type::literalString($id));
    }
    if ($nullable) {
        $arguments[] = new Sdk\Argument(null, false, false, $span, '2', Sdk\Type::literalInt(2));
    }
    $receiver = $method === 'getUser' ? \Symfony\Bundle\SecurityBundle\Security::class : ContainerInterface::class;
    $call = new Sdk\Invocation(
        Sdk\InvocationKind::InstanceMethod,
        $method,
        $receiver,
        Sdk\Type::namedObject($receiver),
        $span,
        $arguments,
    );

    return new Sdk\ReturnTypeProviderContext(
        PHPVersion::fromParts(8, 3),
        new Sdk\Codebase($host, 1, $token, $cache),
        $call,
        new Sdk\TypeComparator($host, 1, $token, $cache),
        $token,
    );
};
$before = new Internal\Analyzer\MetadataCache(1);
$after = new Internal\Analyzer\MetadataCache(2);
$restored = new Internal\Analyzer\MetadataCache(3);
$exists = Internal\Analyzer\Protocol::EXISTS_CLASS_OR_INTERFACE;
$before->existence[$exists][strtolower(Greeter::class)] = true;
$after->existence[$exists][strtolower(Greeter::class)] = false;
$after->existence[$exists][strtolower(Mailer::class)] = true;
$restored->existence[$exists][strtolower(Greeter::class)] = true;
$mappedProvider = new ContainerGetReturnTypeProvider(new ContainerAnalysisCache(static fn() => $explicitMap));
check($mappedProvider->getReturnType($providerContext($before, 'get', 'shop.greeter'))?->encode() === Sdk\Type::namedObject(Greeter::class)->encode(), 'Mapped service resolves in its original analysis');
check($mappedProvider->getReturnType($providerContext($after, 'get', 'shop.greeter')) === null, 'A removed mapped class is not reused in a later analysis');

$path = tempnam(sys_get_temp_dir(), 'symfony-map-');
try {
    file_put_contents($path, json_encode(['shop.greeter' => Greeter::class], JSON_THROW_ON_ERROR));
    $registry = new Sdk\PluginRegistry();
    (new \MagoSymfony\Analyzer\SymfonyPlugin(containerMap: $path, environment: false, containerAutoDiscovery: false))->register($registry);
    foreach ($registry->getMethodReturnTypeProviders() as $provider) {
        if ($provider instanceof ContainerGetReturnTypeProvider) {
            $services = $provider;
        }
        if ($provider instanceof \MagoSymfony\Analyzer\Providers\ParameterReturnTypeProvider) {
            $parameters = $provider;
        }
    }
    check(isset($services, $parameters), 'An initially parameterless map supports later parameter additions');
    $getNullable = static fn($cache) => $services->getReturnType($providerContext($cache, 'get', 'shop.greeter', true))?->encode();
    $getName = static fn($cache) => $parameters->getReturnType($providerContext($cache, 'getParameter', 'app.name'))?->getLiteralString();
    check($getNullable($before) === Sdk\Type::union(Sdk\Type::namedObject(Greeter::class), Sdk\Type::null())->encode(), 'First nullable service type');
    file_put_contents($path, json_encode(['services' => ['shop.greeter' => Mailer::class], 'parameters' => ['app.name' => 'one']], JSON_THROW_ON_ERROR));
    check($getName($before) === null, 'A second provider shares the first snapshot');
    check($getName($after) === 'one', 'A new analysis picks up the first parameter');
    check($getNullable($after) === Sdk\Type::union(Sdk\Type::namedObject(Mailer::class), Sdk\Type::null())->encode(), 'Rebinding a service updates its nullable type');
    file_put_contents($path, json_encode(['parameters' => ['app.name' => 'two']], JSON_THROW_ON_ERROR));
    check($getName($restored) === 'two', 'A changed parameter replaces its old type');
    check($getNullable($restored) === null, 'A removed service loses its type');
    check($getNullable($before) === Sdk\Type::union(Sdk\Type::namedObject(Greeter::class), Sdk\Type::null())->encode(), 'A later lookup does not overwrite the original snapshot');
    check($services->getReturnType($providerContext($after, 'get', 'shop.greeter'))?->encode() === Sdk\Type::namedObject(Mailer::class)->encode(), 'A nullable lookup does not make the default lookup nullable');
} finally {
    unlink($path);
}

$xmlPath = tempnam(sys_get_temp_dir(), 'symfony-xml-');
try {
    $xml = file_get_contents(__DIR__ . '/container.xml');
    file_put_contents($xmlPath, $xml);
    $xmlCache = new ContainerAnalysisCache(static fn() => \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromOptions(containerXml: $xmlPath));
    $first = $xmlCache->forCodebase($providerContext($before, 'get', 'xml.public.greeter')->codebase);
    check(!$first->services->isPrivateService('xml.public.greeter'), 'The original XML service is public');
    file_put_contents($xmlPath, str_replace('public="true"', 'public="false"', $xml));
    $second = $xmlCache->forCodebase($providerContext($after, 'get', 'xml.public.greeter')->codebase);
    check($second->services->isPrivateService('xml.public.greeter'), 'A rebuilt XML dump updates visibility');
} finally {
    unlink($xmlPath);
}

$userClass = 'SymfonyFixture\\User';
$userProvider = new \MagoSymfony\Analyzer\Providers\SecurityUserReturnTypeProvider($userClass);
foreach ([$before, $restored] as $generation) {
    $generation->existence[$exists][strtolower($userClass)] = true;
    $generation->relations[Internal\Analyzer\Protocol::ALL_ANCESTORS][strtolower($userClass)] = [\Symfony\Component\Security\Core\User\UserInterface::class];
}
$after->existence[$exists][strtolower($userClass)] = false;
check($userProvider->getReturnType($providerContext($before, 'getUser')) !== null, 'Valid user is narrowed');
check($userProvider->getReturnType($providerContext($after, 'getUser')) === null, 'A removed user loses its type');
check($userProvider->getReturnType($providerContext($restored, 'getUser')) !== null, 'A negative user lookup expires with the analysis');

$autoTmpDir = sys_get_temp_dir() . '/mago-symfony-autodiscovery-' . getmypid();
$prevCwd = getcwd();
$prevEnvMap = getenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::ENVIRONMENT_VARIABLE);
$prevEnvXml = getenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE);
mkdir($autoTmpDir . '/.mago', 0777, true);
file_put_contents($autoTmpDir . '/.mago/symfony-container.json', json_encode(['auto.service' => ConcreteGreeter::class]));
try {
    putenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::ENVIRONMENT_VARIABLE);
    putenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE);
    chdir($autoTmpDir);
    $autoDisabled = \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromOptions(autoDiscovery: false);
    $autoEnabled = \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromOptions(autoDiscovery: true);
    check($autoDisabled->classFor('auto.service') === null, 'ServiceClassMap::fromOptions(autoDiscovery: false) skips .mago/symfony-container.json');
    check($autoEnabled->classFor('auto.service') === ConcreteGreeter::class, 'ServiceClassMap::fromOptions(autoDiscovery: true) discovers .mago/symfony-container.json');
} finally {
    if ($prevCwd !== false) {
        chdir($prevCwd);
    }
    if ($prevEnvMap !== false) {
        putenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::ENVIRONMENT_VARIABLE . '=' . $prevEnvMap);
    }
    if ($prevEnvXml !== false) {
        putenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE . '=' . $prevEnvXml);
    }
    @unlink($autoTmpDir . '/.mago/symfony-container.json');
    @rmdir($autoTmpDir . '/.mago');
    @rmdir($autoTmpDir);
}

/**
 * Registers the plugin into a fresh registry and lists the short class names of
 * its providers and hooks, plus `class initializers` and `entry points` when it
 * registered any declarative ones.
 *
 * @return list<string>
 */
function registeredParts(\Mago\Sdk\Analyzer\Plugin $plugin): array
{
    $registry = new \Mago\Sdk\Analyzer\PluginRegistry();
    $plugin->register($registry);
    $parts = [];
    foreach ([
        ...$registry->getMethodReturnTypeProviders(),
        ...$registry->getClassInitializerProviders(),
        ...$registry->getIssueFilterHooks(),
        ...$registry->getMethodCallAnalysisHooks(),
        ...$registry->getClassLikeAnalysisHooks(),
    ] as $registered) {
        $parts[(new ReflectionClass($registered))->getShortName()] = true;
    }
    // Mago SDKs before 1.62.0 don't have declarative class initializers.
    if (
        method_exists($registry, 'getClassInitializers')
        && ($registry->getClassInitializers() !== [] || $registry->getAttributedClassInitializers() !== [])
    ) {
        $parts['class initializers'] = true;
    }
    if ($registry->getEntryPoints() !== [] || $registry->getAttributedEntryPoints() !== []) {
        $parts['entry points'] = true;
    }
    $names = array_keys($parts);
    sort($names);

    return $names;
}

$declarativeInitializers = method_exists(\Mago\Sdk\Analyzer\PluginRegistry::class, 'registerAttributedClassInitializer');
$featureGroups = [
    'container' => ['ContainerGetAccessHook', 'ContainerGetReturnTypeProvider', 'ParameterReturnTypeProvider'],
    'http' => [
        'ControllerAttributesReturnTypeProvider',
        'HeaderBagGetReturnTypeProvider',
        'ParameterBagEnumReturnTypeProvider',
        'RequestFormatReturnTypeProvider',
        'RequestPreferredLanguageReturnTypeProvider',
        'ResponseHeaderBagCookiesReturnTypeProvider',
    ],
    'form' => ['FormGetErrorsReturnTypeProvider'],
    'serializer' => ['SerializerReturnTypeProvider'],
    'messenger' => ['WrappedExceptionsReturnTypeProvider'],
    'console' => ['ConsoleCommandArgumentsHook', 'ConsoleHelperReturnTypeProvider'],
    'security' => ['SecurityUserReturnTypeProvider'],
    'initializers' => [
        'RequiredPropertyIssueFilter',
        $declarativeInitializers ? 'class initializers' : 'RequiredInitializerProvider',
    ],
    'entryPoints' => ['entry points'],
];
$switchOptions = [
    'treeBuilder' => false,
    'containerXml' => __DIR__ . '/container.xml',
    'userClass' => 'SymfonyFixture\\User',
];
$allParts = array_merge(...array_values($featureGroups));
sort($allParts);
check(
    registeredParts(\MagoSymfony\SymfonyExtension::plugins(...$switchOptions)[0]) === $allParts,
    'SymfonyExtension::plugins() registers every feature group by default',
);
foreach ($featureGroups as $feature => $groupParts) {
    $switchedOff = \MagoSymfony\SymfonyExtension::plugins(...$switchOptions, ...[$feature => false]);
    check(
        count($switchedOff) === 1 && $switchedOff[0]->getDefinition()->identifier === 'symfony',
        "SymfonyExtension::plugins({$feature}: false) keeps the symfony plugin",
    );
    check(
        registeredParts($switchedOff[0]) === array_values(array_diff($allParts, $groupParts)),
        "SymfonyExtension::plugins({$feature}: false) removes only the {$feature} providers and hooks",
    );
}
$allOff = \MagoSymfony\SymfonyExtension::plugins(
    ...$switchOptions,
    ...array_fill_keys(array_keys($featureGroups), false),
);
check(
    count($allOff) === 1
    && $allOff[0]->getDefinition()->identifier === 'symfony'
    && registeredParts($allOff[0]) === [],
    'SymfonyExtension::plugins() with every feature off keeps an empty symfony plugin',
);

$prevSwitchEnvXml = getenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE);
try {
    putenv(\MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE . '=' . __DIR__ . '/missing-container.xml');
    check(
        !in_array(
            'ContainerGetReturnTypeProvider',
            registeredParts(\MagoSymfony\SymfonyExtension::plugins(
                treeBuilder: false,
                containerXml: __DIR__ . '/missing-container.xml',
                container: false,
            )[0]),
            true,
        ),
        'SymfonyExtension::plugins(container: false) does not load a container file, even from a bad path',
    );
} finally {
    putenv(
        \MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE
        . ($prevSwitchEnvXml !== false ? '=' . $prevSwitchEnvXml : ''),
    );
}

/**
 * Returns the strict unknown-service flag of the registered ContainerGetAccessHook,
 * or null when the plugin didn't register one.
 */
function strictUnknownServicesOf(\Mago\Sdk\Analyzer\Plugin $plugin): ?bool
{
    $registry = new \Mago\Sdk\Analyzer\PluginRegistry();
    $plugin->register($registry);
    foreach ($registry->getMethodCallAnalysisHooks() as $hook) {
        if ($hook instanceof \MagoSymfony\Analyzer\Providers\ContainerGetAccessHook) {
            $value = (new ReflectionProperty($hook, 'strictUnknownServices'))->getValue($hook);
            check(is_bool($value), 'ContainerGetAccessHook::$strictUnknownServices is a bool');

            return $value;
        }
    }

    return null;
}

$environmentVariables = [
    \MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE => __DIR__ . '/missing-container.xml',
    \MagoSymfony\Analyzer\Providers\ServiceClassMap::ENVIRONMENT_VARIABLE => __DIR__ . '/missing-container-map.json',
    \MagoSymfony\Analyzer\Providers\SecurityUserReturnTypeProvider::ENVIRONMENT_VARIABLE => 'SymfonyFixture\\User',
    \MagoSymfony\Analyzer\Providers\ServiceClassMap::STRICT_UNKNOWN_SERVICES_VARIABLE => '1',
];
$previousEnvironment = [];
foreach ($environmentVariables as $name => $value) {
    $previousEnvironment[$name] = getenv($name);
    putenv($name . '=' . $value);
}
try {
    try {
        registeredParts(\MagoSymfony\SymfonyExtension::plugins(treeBuilder: false, containerAutoDiscovery: false)[0]);
        throw new LogicException('register() must fail on a bad MAGO_SYMFONY_CONTAINER_XML path by default');
    } catch (RuntimeException $exception) {
        check(
            str_contains($exception->getMessage(), \MagoSymfony\Analyzer\Providers\ServiceClassMap::XML_ENVIRONMENT_VARIABLE),
            'SymfonyExtension::plugins() reads MAGO_SYMFONY_CONTAINER_XML by default',
        );
    }

    $withoutEnvironment = registeredParts(\MagoSymfony\SymfonyExtension::plugins(
        treeBuilder: false,
        containerAutoDiscovery: false,
        environment: false,
    )[0]);
    check(
        !in_array('SecurityUserReturnTypeProvider', $withoutEnvironment, true)
        && !in_array('ContainerGetAccessHook', $withoutEnvironment, true)
        && !in_array('ParameterReturnTypeProvider', $withoutEnvironment, true),
        'SymfonyExtension::plugins(environment: false) ignores the container paths and the user class from the environment',
    );
    check(
        \MagoSymfony\Analyzer\Providers\ServiceClassMap::fromOptions(autoDiscovery: false, environment: false)->classFor('shop.greeter') === null,
        'ServiceClassMap::fromOptions(environment: false) ignores the container environment variables',
    );
    check(
        strictUnknownServicesOf(\MagoSymfony\SymfonyExtension::plugins(
            treeBuilder: false,
            containerXml: __DIR__ . '/container.xml',
            environment: false,
        )[0]) === false,
        'SymfonyExtension::plugins(environment: false) ignores MAGO_SYMFONY_STRICT_CONTAINER_SERVICES',
    );
    check(
        strictUnknownServicesOf(\MagoSymfony\SymfonyExtension::plugins(
            treeBuilder: false,
            containerXml: __DIR__ . '/container.xml',
        )[0]) === true,
        'SymfonyExtension::plugins() reads MAGO_SYMFONY_STRICT_CONTAINER_SERVICES by default',
    );
    check(
        strictUnknownServicesOf(\MagoSymfony\SymfonyExtension::plugins(
            treeBuilder: false,
            containerXml: __DIR__ . '/container.xml',
            strictContainerServices: false,
        )[0]) === false,
        'SymfonyExtension::plugins(strictContainerServices: false) overrides MAGO_SYMFONY_STRICT_CONTAINER_SERVICES',
    );
    check(
        strictUnknownServicesOf(\MagoSymfony\SymfonyExtension::plugins(
            treeBuilder: false,
            containerXml: __DIR__ . '/container.xml',
            environment: false,
            strictContainerServices: true,
        )[0]) === true,
        'SymfonyExtension::plugins(environment: false, strictContainerServices: true) turns on symfony/unknown-service-id',
    );
    check(
        in_array(
            'SecurityUserReturnTypeProvider',
            registeredParts(\MagoSymfony\SymfonyExtension::plugins(
                treeBuilder: false,
                containerAutoDiscovery: false,
                userClass: 'SymfonyFixture\\User',
                environment: false,
            )[0]),
            true,
        ),
        'SymfonyExtension::plugins(environment: false) keeps an explicit userClass',
    );
} finally {
    foreach ($previousEnvironment as $name => $value) {
        putenv($name . ($value !== false ? '=' . $value : ''));
    }
}

fwrite(STDOUT, "Symfony runtime contracts PASS\n\n");
