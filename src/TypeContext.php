<?php

declare(strict_types=1);

namespace Componenta\Types;

use Componenta\Types\Exception\InvalidTypeException;
use ReflectionClass;
use ReflectionMethod;
use Error;

/** Immutable snapshot of the effective declaring scope and late-static binding target. */
final readonly class TypeContext
{
    /** @var class-string */
    public string $declaringClass;

    /** @var class-string|null */
    public ?string $calledClass;

    /** @var class-string|null */
    public ?string $callableScope;

    /** @var class-string|null */
    private ?string $parentClass;

    /**
     * @param ReflectionClass<object> $declaringClass
     * @param ReflectionClass<object>|null $calledClass
     * @throws InvalidTypeException
     */
    public function __construct(
        ReflectionClass $declaringClass,
        ?ReflectionClass $calledClass = null,
        public ?object $receiver = null,
    ) {
        // ReflectionClass is mutable and extensible; do not retain borrowed reflectors.
        $declaringClass = self::snapshot($declaringClass);
        $calledClass = $calledClass === null ? null : self::snapshot($calledClass);
        if ($declaringClass->isTrait()) {
            throw new InvalidTypeException('Use the effective consuming class as the declaring scope of a trait.');
        }
        if ($calledClass !== null && ($calledClass->isTrait()
            || $calledClass->isInterface()
            || !is_a($calledClass->getName(), $declaringClass->getName(), true))) {
            throw new InvalidTypeException('Called class must be compatible with the declaring class.');
        }

        if ($receiver !== null) {
            $declaration = $declaringClass->getName();
            if (!$receiver instanceof $declaration) {
                throw new InvalidTypeException('Receiver must be compatible with the declaring class.');
            }
            if ($calledClass !== null && $calledClass->getName() !== $receiver::class) {
                throw new InvalidTypeException('Called class must equal the receiver class.');
            }
        }

        $parent = $declaringClass->getParentClass();
        $this->declaringClass = $declaringClass->getName();
        $this->calledClass = $receiver !== null ? $receiver::class : $calledClass?->getName();
        $this->callableScope = $declaringClass->isUserDefined() ? $this->declaringClass : null;
        $this->parentClass = $parent === false ? null : $parent->getName();
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @return ReflectionClass<object>
     * @throws InvalidTypeException
     */
    private static function snapshot(ReflectionClass $reflection): ReflectionClass
    {
        try {
            // Invoke the engine implementation, not a userland override that can
            // report a different class or mutate the borrowed reflector.
            /** @var class-string $name */
            $name = (new ReflectionMethod(ReflectionClass::class, 'getName'))->invoke($reflection);
        } catch (Error $error) {
            throw new InvalidTypeException('The reflection scope must be initialized.', previous: $error);
        }

        return new ReflectionClass($name);
    }

    /** @return class-string */
    public function resolve(string $name): string
    {
        return match ($name) {
            'self' => $this->declaringClass,
            'parent' => $this->parentClass
                ?? throw new InvalidTypeException('parent requires a declaring class with a parent.'),
            'static' => $this->calledClass
                ?? throw new InvalidTypeException('static requires an explicit called class.'),
            default => throw new InvalidTypeException('Expected self, parent or static.'),
        };
    }
}
