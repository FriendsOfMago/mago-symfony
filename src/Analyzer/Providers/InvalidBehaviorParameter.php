<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\Codebase;

/**
 * Finds the name of the invalid-behavior parameter of a container's get() method.
 *
 * Containers can rename it. Drupal's container names it $invalid_behavior.
 *
 * @internal
 */
final class InvalidBehaviorParameter
{
    private const DEFAULT_NAME = 'invalidBehavior';

    /**
     * Returns the name of the second parameter of get() on the given class, without the `$`.
     *
     * Falls back to Symfony's name when the class or its get() method isn't in the codebase.
     */
    public static function nameFor(Codebase $codebase, ?string $class): string
    {
        $method = $class === null ? null : $codebase->getDeclaringMethod($class, 'get');
        $name = $method?->parameters[1]->name ?? null;

        return $name === null ? self::DEFAULT_NAME : ltrim($name, characters: '$');
    }
}
