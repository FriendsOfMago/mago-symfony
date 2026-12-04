<?php

declare(strict_types=1);

namespace SymfonyFixtureXml;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Serializer;

interface PointInTime
{
    public function label(): string;
}

/**
 * Turns a point in time into Unix seconds, so denormalize() returns an int for the PointInTime type.
 */
final class EpochSecondsDenormalizer implements DenormalizerInterface
{
    /**
     * @return mixed Unix seconds for PointInTime, the data as given otherwise.
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        return is_numeric($data) ? (int) $data : $data;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === PointInTime::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [PointInTime::class => true];
    }
}

/**
 * Narrows the denormalize() return to int.
 */
final class IntegerDenormalizer implements DenormalizerInterface
{
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): int
    {
        return is_numeric($data) ? (int) $data : 0;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === PointInTime::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [PointInTime::class => true];
    }
}

final class AppSerializer extends Serializer {}

final class SerializerUserDenormalizer
{
    public function narrowedOverride(IntegerDenormalizer $denormalizer): int
    {
        return $denormalizer->denormalize('1700000000', PointInTime::class) + 1;
    }

    public function inheritedSymfonySerializer(AppSerializer $serializer): string
    {
        $event = $serializer->deserialize('{"name":"a"}', DomainEvent::class, 'json');
        $events = $serializer->denormalize([['name' => 'b']], DomainEvent::class . '[]');

        $names = [$event->name];
        foreach ($events as $listed) {
            $names[] = $listed->name;
        }

        return implode(':', $names);
    }
}
