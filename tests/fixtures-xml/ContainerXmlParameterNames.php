<?php

declare(strict_types=1);

namespace SymfonyFixtureXml;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Names the flag parameter $invalid_behavior, like Drupal's container.
 */
abstract class SnakeCaseXmlContainer implements ContainerInterface
{
    abstract public function get(string $id, int $invalid_behavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object;
}

abstract class AltSnakeCaseXmlContainer implements ContainerInterface
{
    abstract public function get(string $id, int $invalid_behavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object;
}

final class ContainerXmlParameterNames
{
    public function privateLookups(SnakeCaseXmlContainer $container): void
    {
        $container->get('xml.private.greeter', invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->get(invalid_behavior: ContainerInterface::IGNORE_ON_INVALID_REFERENCE, id: 'xml.private.greeter');
        $container->get('xml.private.greeter', invalid_behavior: ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE);
    }

    public function unionAllSnakeCase(SnakeCaseXmlContainer|AltSnakeCaseXmlContainer $container): void
    {
        $container->get('xml.private.greeter', invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->get('xml.private.greeter', invalid_behavior: ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE);
    }

    public function unionMixed(SnakeCaseXmlContainer|ContainerInterface $container): void
    {
        $container->get('xml.private.greeter', invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->get('xml.private.greeter', invalidBehavior: ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
