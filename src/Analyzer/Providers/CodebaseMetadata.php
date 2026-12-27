<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\Codebase;
use ReflectionException;
use ReflectionProperty;

/**
 * Mago creates a Codebase per request but shares its metadata cache for one
 * analysis generation. A new analysis replaces that cache, including in watch mode.
 *
 * @internal
 */
final class CodebaseMetadata
{
    private static ?ReflectionProperty $property = null;
    private static bool $unavailable = false;

    public static function cache(Codebase $codebase): ?object
    {
        if (self::$unavailable) {
            return null;
        }

        try {
            self::$property ??= new ReflectionProperty(Codebase::class, 'cache');
            $cache = self::$property->getValue($codebase);
            return is_object($cache) ? $cache : null;
        } catch (ReflectionException) {
            self::$unavailable = true;
            return null;
        }
    }
}
