<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Closure;
use Mago\Sdk\Analyzer\Codebase;
use WeakMap;

/**
 * Share a single container read across all providers in each worker generation.
 *
 * @internal
 */
final class ContainerAnalysisCache
{
    /** @var WeakMap<object, ContainerAnalysis> */
    private WeakMap $analyses;

    /** @param Closure(): ServiceClassMap $load */
    public function __construct(private readonly Closure $load)
    {
        $this->analyses = new WeakMap();
    }

    public function forCodebase(Codebase $codebase): ContainerAnalysis
    {
        // Fall back to request scope if the SDK no longer exposes the shared cache.
        $key = CodebaseMetadata::cache($codebase) ?? $codebase;

        return $this->analyses[$key] ??= new ContainerAnalysis(($this->load)());
    }
}
