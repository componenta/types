<?php

declare(strict_types=1);

namespace Componenta\Types;

use InvalidArgumentException;

/**
 * Runtime categories, with optional callable precedence over the underlying type.
 */
enum ValueType: string
{
    case Null = 'null';
    case Bool = 'bool';
    case Int = 'int';
    case Float = 'float';
    case String = 'string';
    case Array = 'array';
    case Object = 'object';
    case Callable = 'callable';
    /** Includes both open and closed handles. */
    case Resource = 'resource';

    /** Determine the runtime category according to the selected mode. */
    public static function of(mixed $value, TypeMode $mode = TypeMode::CallableFirst): self
    {
        if ($mode === TypeMode::CallableFirst) {
            // Use global scope rather than granting access to the enum's class scope.
            // Binding to null is guaranteed to succeed and initialized only once.
            /** @var \Closure(mixed): bool $isCallable */
            static $isCallable = \Closure::bind(
                static fn(mixed $candidate): bool => \is_callable($candidate),
                null,
                null,
            );

            if ($isCallable($value)) {
                return self::Callable;
            }
        }

        $native = \gettype($value);

        return match ($native) {
            'NULL' => self::Null,
            'boolean' => self::Bool,
            'integer' => self::Int,
            'double' => self::Float,
            'resource (closed)' => self::Resource,
            default => self::from($native),
        };
    }

    /**
     * Return the exact class name of an object, or the canonical name of its non-object type.
     *
     * @return non-empty-string
     */
    public static function nameOf(mixed $value, TypeMode $mode = TypeMode::CallableFirst): string
    {
        if (\is_object($value)) {
            return $value::class;
        }

        return self::of($value, $mode)->value;
    }

    /**
     * Return the detected category if it matches any expected type.
     *
     * CallableFirst is used only when Callable is among the expected types.
     * Each literal %s in a non-empty message is replaced with the actual category name.
     * An empty message uses a diagnostic listing the expected and actual categories.
     *
     * @throws InvalidArgumentException If none of the expected types matches.
     */
    public static function expect(
        string $message,
        mixed $value,
        self $expected,
        self ...$other,
    ): self {
        // All haystack entries are cases of this enum; loose equality is equivalent.
        $mode = $expected === self::Callable || \in_array(self::Callable, $other, true) // @pest-mutate-ignore: TrueToFalse
            ? TypeMode::CallableFirst
            : TypeMode::Native;
        $actual = self::of($value, $mode);

        if ($actual === $expected || \in_array($actual, $other, true)) { // @pest-mutate-ignore: TrueToFalse
            return $actual;
        }

        throw new InvalidArgumentException($message === ''
            ? \sprintf(
                'Expected one of [%s], got %s.',
                \implode(', ', \array_map(static fn(self $type): string => $type->value, [$expected, ...$other])),
                $actual->value,
            )
            : \str_replace('%s', $actual->value, $message),
        );
    }
}
