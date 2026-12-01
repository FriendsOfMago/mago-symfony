<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\ClassInitializerProvider;
use Mago\Sdk\Analyzer\ClassInitializerProviderContext;
use Mago\Sdk\Analyzer\ClassTarget;
use Mago\Sdk\Analyzer\Metadata\MethodFields;
use Mago\Sdk\Analyzer\Type\Visibility;

/**
 * Recognizes Symfony lifecycle initializers (AbstractController::setContainer,
 * Command::initialize, ConstraintValidator::initialize, InputAwareHelper::setInput)
 * and methods marked with #[Symfony\Contracts\Service\Attribute\Required].
 *
 * @internal
 */
final class RequiredInitializerProvider implements ClassInitializerProvider
{
    private const REQUIRED_ATTRIBUTE = 'Symfony\\Contracts\\Service\\Attribute\\Required';

    /** @var array<non-empty-string, non-empty-string> */
    private const CLASS_INITIALIZERS = [
        'symfony\\bundle\\frameworkbundle\\controller\\abstractcontroller' => 'setContainer',
        'symfony\\component\\console\\command\\command' => 'initialize',
        'symfony\\component\\validator\\constraintvalidator' => 'initialize',
        'symfony\\component\\console\\helper\\inputawarehelper' => 'setInput',
    ];

    public function getTargets(): array
    {
        return [
            ClassTarget::any(),
        ];
    }

    public function getClassInitializers(ClassInitializerProviderContext $context): array
    {
        if ($context->class->properties === []) {
            return [];
        }

        /** @var list<non-empty-string> $initializers */
        $initializers = [];
        $className = $context->class->name;

        $selfInitializer = self::CLASS_INITIALIZERS[strtolower($className)] ?? null;
        if ($selfInitializer !== null) {
            $initializers[] = $selfInitializer;
        }

        foreach ($context->class->parentClasses as $parent) {
            $parentInitializer = self::CLASS_INITIALIZERS[strtolower($parent)] ?? null;
            if ($parentInitializer !== null) {
                $initializers[] = $parentInitializer;
            }
        }

        $requiredMethods = $context->codebase->findMethods(
            class: $className,
            withAnyAttribute: [self::REQUIRED_ATTRIBUTE],
            fields: MethodFields::METHOD_DETAILS,
        );
        foreach ($requiredMethods as $method) {
            if ($method->visibility !== Visibility::Public || $method->static === true) {
                continue;
            }
            $member = $method->method->member;
            if ($member !== '') {
                $initializers[] = $member;
            }
        }

        return array_values(array_unique($initializers));
    }
}
