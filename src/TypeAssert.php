<?php

declare(strict_types=1);

namespace Componenta\Types;

use Componenta\Types\Exception\InvalidTypeException;
use Componenta\Types\Exception\TypeMismatchException;
use ReflectionType;

/** Non-coercing guards; error messages contain types, not value contents. */
final class TypeAssert
{
    /** @codeCoverageIgnore Static-only utility; the constructor is intentionally inaccessible. */
    private function __construct() {}

    /** @throws TypeMismatchException|InvalidTypeException */
    public static function matches(
        mixed $value,
        BuiltinType|string|ReflectionType $type,
        TypeMatchMode $mode = TypeMatchMode::Exact,
        ?TypeContext $context = null,
    ): void {
        if (!TypeMatcher::matches($value, $type, $mode, $context)) {
            $expected = $type instanceof BuiltinType ? $type->value : $type;
            throw new TypeMismatchException(sprintf('Expected %s, got %s.', $expected, get_debug_type($value)));
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @phpstan-assert T $value
     * @psalm-assert T $value
     * @throws TypeMismatchException
     */
    public static function instanceOf(mixed $value, string $class): void
    {
        if (!$value instanceof $class) {
            throw new TypeMismatchException(sprintf('Expected instance of %s, got %s.', $class, get_debug_type($value)));
        }
    }

    /**
     * @phpstan-assert !null $value
     * @psalm-assert !null $value
     * @throws TypeMismatchException
     */
    public static function notNull(mixed $value): void
    {
        if ($value === null) {
            throw new TypeMismatchException('Expected a non-null value.');
        }
    }
}
