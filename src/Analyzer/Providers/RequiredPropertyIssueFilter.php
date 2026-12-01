<?php

declare(strict_types=1);

namespace AlfredBez\MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Metadata\TypeMetadata;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ReferenceType;
use Mago\Sdk\Analyzer\Type\ReferenceTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;

/**
 * Filters `uninitialized-property` and `missing-constructor` diagnostics for non-readonly
 * public writable properties injected by Symfony's AutowireRequiredPropertiesPass via
 * #[Symfony\Contracts\Service\Attribute\Required].
 *
 * Bare builtin types (scalar, array, mixed, object, iterable, callable) require a
 * Symfony\Component\DependencyInjection\Attribute\Autowire attribute (or subclass);
 * otherwise Symfony only autowires class or interface service types.
 *
 * @internal
 */
final class RequiredPropertyIssueFilter implements IssueFilterHook
{
    private const REQUIRED_ATTRIBUTE = 'Symfony\\Contracts\\Service\\Attribute\\Required';
    private const LOWER_REQUIRED_ATTRIBUTE = 'symfony\\contracts\\service\\attribute\\required';
    private const LOWER_AUTOWIRE_ATTRIBUTE = 'symfony\\component\\dependencyinjection\\attribute\\autowire';

    private const UNINITIALIZED_PATTERN = '/^Property `(\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)` is not initialized in the constructor of class `([^`]+)`\./';
    private const MISSING_CONSTRUCTOR_PATTERN = '/^Class `([^`]+)` has typed properties without default values but no constructor to initialize them\./';
    private const MISSING_PROPS_NOTE_PATTERN = '/^Properties requiring initialization:\s+(\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*(?:,\s*\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)*)$/';

    public function getCodes(): array
    {
        return ['uninitialized-property', 'missing-constructor'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        if (!$context->codebase->classLikeExists(self::REQUIRED_ATTRIBUTE)) {
            return IssueFilterDecision::Keep;
        }

        $issue = $context->issue;
        $suppress = match ($issue->code) {
            'uninitialized-property' => self::shouldSuppressUninitializedProperty($context->codebase, $issue->message),
            'missing-constructor' => self::shouldSuppressMissingConstructor(
                $context->codebase,
                $issue->message,
                $issue->notes,
            ),
            default => false,
        };

        return $suppress ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }

    private static function shouldSuppressUninitializedProperty(Codebase $codebase, string $message): bool
    {
        $matches = [];
        if (preg_match(self::UNINITIALIZED_PATTERN, $message, $matches) !== 1) {
            return false;
        }

        $property = $codebase->getDeclaringProperty($matches[2], $matches[1]);

        return $property !== null && self::isRequiredInjectableProperty($codebase, $property);
    }

    /**
     * Suppresses `missing-constructor` only when EVERY uninitialized property named by the
     * diagnostic (or on the class when the note format is unrecognized) is satisfied by
     * #[Required] + injectable/autowired rules.
     *
     * @param list<non-empty-string> $notes
     */
    private static function shouldSuppressMissingConstructor(Codebase $codebase, string $message, array $notes): bool
    {
        $matches = [];
        if (preg_match(self::MISSING_CONSTRUCTOR_PATTERN, $message, $matches) !== 1) {
            return false;
        }

        $className = $matches[1];
        $listedProperties = self::extractListedProperties($notes);
        if ($listedProperties !== null) {
            if ($listedProperties === []) {
                return false;
            }

            $identifiers = [];
            foreach ($listedProperties as $propertyName) {
                $identifiers[] = new MemberIdentifier($className, $propertyName);
            }

            foreach ($codebase->getMultipleDeclaringProperties($identifiers) as $property) {
                if ($property === null || !self::isRequiredInjectableProperty($codebase, $property)) {
                    return false;
                }
            }

            return true;
        }

        $class = $codebase->getClassLike($className);
        if ($class === null || $class->properties === []) {
            return false;
        }

        $identifiers = [];
        foreach ($class->properties as $propertyName) {
            $identifiers[] = new MemberIdentifier($className, $propertyName);
        }

        $checkedAny = false;
        foreach ($codebase->getMultipleDeclaringProperties($identifiers) as $property) {
            if ($property === null || !self::requiresInitialization($property)) {
                continue;
            }

            $checkedAny = true;
            if (!self::isRequiredInjectableProperty($codebase, $property)) {
                return false;
            }
        }

        return $checkedAny;
    }

    /**
     * @param list<non-empty-string> $notes
     * @return list<string>|null
     */
    private static function extractListedProperties(array $notes): ?array
    {
        foreach ($notes as $note) {
            $matches = [];
            if (preg_match(self::MISSING_PROPS_NOTE_PATTERN, $note, $matches) === 1) {
                $parts = explode(',', $matches[1]);
                $names = [];
                foreach ($parts as $part) {
                    $trimmed = trim($part);
                    if ($trimmed !== '') {
                        $names[] = $trimmed;
                    }
                }

                return $names;
            }
        }

        return null;
    }

    private static function requiresInitialization(PropertyMetadata $property): bool
    {
        if (
            $property->declaredType === null
            || $property->flags->contains(MetadataFlags::STATIC)
            || $property->flags->contains(MetadataFlags::VIRTUAL_PROPERTY)
            || $property->flags->contains(MetadataFlags::PROMOTED_PROPERTY)
            || $property->flags->contains(MetadataFlags::HAS_DEFAULT)
        ) {
            return false;
        }

        return true;
    }

    private static function isRequiredInjectableProperty(Codebase $codebase, PropertyMetadata $property): bool
    {
        if (
            $property->readVisibility !== Visibility::Public
            || $property->writeVisibility !== Visibility::Public
            || $property->flags->contains(MetadataFlags::READONLY)
            || $property->flags->contains(MetadataFlags::STATIC)
            || $property->flags->contains(MetadataFlags::VIRTUAL_PROPERTY)
        ) {
            return false;
        }

        $hasRequired = false;
        foreach ($property->attributes as $attribute) {
            if (strtolower(ltrim($attribute->name, '\\')) === self::LOWER_REQUIRED_ATTRIBUTE) {
                $hasRequired = true;
                break;
            }
        }

        if (!$hasRequired) {
            return false;
        }

        $hasAutowire = false;
        foreach ($property->attributes as $attribute) {
            $attrLower = strtolower(ltrim($attribute->name, '\\'));
            if ($attrLower === self::LOWER_REQUIRED_ATTRIBUTE) {
                continue;
            }
            if (self::isAutowireAttribute($attribute->name, $attrLower, $codebase)) {
                $hasAutowire = true;
                break;
            }
        }

        return self::hasInjectableDeclaredType($property->declaredType, $hasAutowire, $codebase);
    }

    private static function isAutowireAttribute(string $attributeName, string $lowerName, Codebase $codebase): bool
    {
        if ($lowerName === self::LOWER_AUTOWIRE_ATTRIBUTE) {
            return true;
        }

        foreach ($codebase->getClassAncestors($attributeName) as $ancestor) {
            if (strtolower(ltrim($ancestor, '\\')) === self::LOWER_AUTOWIRE_ATTRIBUTE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Symfony's AutowireRequiredPropertiesPass skips properties whose native reflection type
     * is not a ReflectionNamedType (untyped, union, and intersection properties), and without
     * an #[Autowire] attribute (or subclass) can only autowire class/interface service types.
     * Unloaded external class/interface types stay injectable; known traits and enums are rejected.
     */
    private static function hasInjectableDeclaredType(
        ?TypeMetadata $declaredType,
        bool $hasAutowire,
        Codebase $codebase,
    ): bool {
        if ($declaredType === null) {
            return false;
        }

        $nonNullAtomic = null;
        foreach ($declaredType->type->atomicTypes as $atomic) {
            if ($atomic instanceof SimpleAtomicType && $atomic->kind === SimpleAtomicTypeKind::Null) {
                continue;
            }

            if (
                ($atomic instanceof NamedObjectType || $atomic instanceof ReferenceType)
                && $atomic->intersections !== null
                && $atomic->intersections !== []
            ) {
                return false;
            }

            if ($nonNullAtomic !== null) {
                return false;
            }

            $nonNullAtomic = $atomic;
        }

        if ($nonNullAtomic === null) {
            return false;
        }

        if ($hasAutowire) {
            return true;
        }

        $className = null;
        if ($nonNullAtomic instanceof NamedObjectType) {
            $className = $nonNullAtomic->name;
        } elseif ($nonNullAtomic instanceof ReferenceType && $nonNullAtomic->kind === ReferenceTypeKind::Symbol) {
            $className = $nonNullAtomic->name;
        }

        if ($className === null || $className === '') {
            return false;
        }

        $classLike = $codebase->getClassLike($className);

        return $classLike === null
            || $classLike->kind === ClassLikeKind::Class_
            || $classLike->kind === ClassLikeKind::Interface;
    }
}
