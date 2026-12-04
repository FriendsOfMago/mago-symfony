<?php

declare(strict_types=1);

namespace SymfonyFixture;

use Symfony\Component\DependencyInjection\ContainerInterface;

final class ContainerParameterNamesNegative
{
    public function nullableFlag(SnakeCaseContainer $container): void
    {
        $container->get('shop.greeter', invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE)->greet('world');
        $container->get(invalid_behavior: ContainerInterface::NULL_ON_INVALID_REFERENCE, id: 'shop.greeter')->greet('world');
    }

    /**
     * @param array{string, int} $arguments
     * @param array{int} $rest
     */
    public function spread(ContainerInterface $container, array $arguments, array $rest): void
    {
        $container->get(...$arguments)->greet('world');
        $container->get('shop.greeter', ...$rest)->greet('world');
    }
}
