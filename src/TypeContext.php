<?php

declare(strict_types=1);

namespace Componenta\Types;

use Componenta\Types\Exception\InvalidTypeException;
use ReflectionClass;

/** Effective declaring scope and optional explicit late-static binding target. */
final readonly class TypeContext
{
    /**
     * @param ReflectionClass<object> $declaringClass
     * @param ReflectionClass<object>|null $calledClass
     * @throws InvalidTypeException
     */
    public function __construct(
        public ReflectionClass $declaringClass,
        public ?ReflectionClass $calledClass = null,
    ) {
        if ($calledClass !== null && ($calledClass->isTrait()
            || !is_a($calledClass->getName(), $declaringClass->getName(), true))) {
            throw new InvalidTypeException('Called class must be compatible with the declaring class.');
        }
    }

    /** @return class-string */
    public function resolve(string $name): string
    {
        return match ($name) {
            'self' => $this->declaringClass->getName(),
            'parent' => ($parent = $this->declaringClass->getParentClass()) !== false
                ? $parent->getName()
                : throw new InvalidTypeException('parent requires a declaring class with a parent.'),
            'static' => $this->calledClass?->getName()
                ?? throw new InvalidTypeException('static requires an explicit called class.'),
            default => throw new InvalidTypeException('Expected self, parent or static.'),
        };
    }
}
