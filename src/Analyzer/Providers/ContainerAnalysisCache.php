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
        // Repeated lookups on one request can skip the metadata lookup.
        return $this->analyses[$codebase] ??= $this->forGeneration($codebase);
    }

    private function forGeneration(Codebase $codebase): ContainerAnalysis
    {
        $key = CodebaseMetadata::cache($codebase);
        if ($key === null) {
            return new ContainerAnalysis(($this->load)());
        }

        return $this->analyses[$key] ??= new ContainerAnalysis(($this->load)());
    }
}
