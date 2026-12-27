<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\Type;

/**
 * A container snapshot and the types derived from it in one analysis.
 *
 * @internal
 */
final class ContainerAnalysis
{
    /** @var array<string, Type|null> */
    public array $serviceTypes = [];

    /** @var array<string, Type> */
    public array $nullableTypes = [];

    /** @var array<string, Type|null> */
    public array $parameterTypes = [];

    public function __construct(public readonly ServiceClassMap $services) {}
}
