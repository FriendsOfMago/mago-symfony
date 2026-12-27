<?php

declare(strict_types=1);

namespace MagoSymfony\Analyzer\Providers;

use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use WeakMap;

/**
 * Narrows Symfony Security getUser() return types to a configured UserInterface
 * implementation when MAGO_SYMFONY_USER_CLASS is explicitly set.
 *
 * @internal
 */
final class SecurityUserReturnTypeProvider implements MethodReturnTypeProvider
{
    public const ENVIRONMENT_VARIABLE = 'MAGO_SYMFONY_USER_CLASS';

    private const USER_INTERFACE = 'Symfony\\Component\\Security\\Core\\User\\UserInterface';
    private const LOWER_USER_INTERFACE = 'symfony\\component\\security\\core\\user\\userinterface';

    /** @var WeakMap<object, Type|false> */
    private WeakMap $userTypes;

    public function __construct(private readonly string $userClass)
    {
        $this->userTypes = new WeakMap();
    }

    public static function configuredUserClass(): ?string
    {
        $configured = getenv(self::ENVIRONMENT_VARIABLE);
        if ($configured === false) {
            return null;
        }

        $normalized = ltrim(trim($configured), '\\');

        return $normalized !== '' ? $normalized : null;
    }

    public function getTargets(): array
    {
        return [
            MethodTarget::exact('Symfony\\Bundle\\FrameworkBundle\\Controller\\AbstractController', 'getUser'),
            MethodTarget::exact('Symfony\\Bundle\\SecurityBundle\\Security', 'getUser'),
            MethodTarget::exact('Symfony\\Component\\Security\\Core\\Security', 'getUser'),
            MethodTarget::exact('Symfony\\Component\\Security\\Core\\Authentication\\Token\\TokenInterface', 'getUser'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $key = CodebaseMetadata::cache($context->codebase) ?? $context->codebase;
        $type = $this->userTypes[$key] ??= $this->resolveUserType($context);

        return $type === false ? null : $type;
    }

    private function resolveUserType(ReturnTypeProviderContext $context): Type|false
    {
        if (!$context->codebase->classOrInterfaceExists($this->userClass)) {
            fwrite(
                STDERR,
                "mago-symfony: " . self::ENVIRONMENT_VARIABLE . " `{$this->userClass}` does not exist in the analyzed codebase; Security getUser() will not be narrowed.\n",
            );
            return false;
        }

        if (!$this->implementsUserInterface($context)) {
            fwrite(
                STDERR,
                "mago-symfony: " . self::ENVIRONMENT_VARIABLE . " `{$this->userClass}` does not implement " . self::USER_INTERFACE . "; Security getUser() will not be narrowed.\n",
            );
            return false;
        }

        return Type::union(
            Type::namedObject($this->userClass),
            Type::null(),
        );
    }

    private function implementsUserInterface(ReturnTypeProviderContext $context): bool
    {
        if (strtolower($this->userClass) === self::LOWER_USER_INTERFACE) {
            return true;
        }

        foreach ($context->codebase->getClassAncestors($this->userClass) as $ancestor) {
            if (strtolower($ancestor) === self::LOWER_USER_INTERFACE) {
                return true;
            }
        }

        return false;
    }
}
