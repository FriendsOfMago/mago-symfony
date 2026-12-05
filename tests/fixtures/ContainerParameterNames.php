<?php

declare(strict_types=1);

namespace SymfonyFixture;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Names the flag parameter $invalid_behavior, like Drupal's container.
 */
abstract class SnakeCaseContainer implements ContainerInterface
{
    abstract public function get(string $id, int $invalid_behavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object;
}

final class ContainerParameterNames
{
    public function throwing(SnakeCaseContainer $container): void
    {
        $container->get('shop.greeter', invalid_behavior: ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE)->greet('world');
        $container->get(invalid_behavior: ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, id: 'shop.greeter')->greet('world');
    }

    public function guarded(SnakeCaseContainer $container): void
    {
        $container->get('shop.greeter', invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE)?->greet('world');
    }
}
