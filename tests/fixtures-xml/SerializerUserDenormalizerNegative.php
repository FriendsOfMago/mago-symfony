<?php

declare(strict_types=1);

namespace SymfonyFixtureXml;

final class SerializerUserDenormalizerNegative
{
    public function mixedOverride(EpochSecondsDenormalizer $denormalizer): void
    {
        $denormalizer->denormalize('1700000000', PointInTime::class)->getTimestamp();
    }
}
