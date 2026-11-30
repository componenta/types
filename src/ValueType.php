<?php

declare(strict_types=1);

namespace Componenta\Types;

/**
 * Runtime categories, with callable taking precedence over the underlying type.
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
    case Resource = 'resource';
    case ClosedResource = 'resource (closed)';
    case Unknown = 'unknown type';

    /** Determine the runtime category; publicly callable values take precedence. */
    public static function of(mixed $value): self
    {
        // Use global scope rather than granting access to the enum's class scope.
        // Binding to null is guaranteed to succeed and initialized only once.
        /** @var \Closure(mixed): bool $isCallable */
        static $isCallable = \Closure::bind(
            static fn(mixed $candidate): bool => is_callable($candidate),
            null,
            null,
        );

        if ($isCallable($value)) {
            return self::Callable;
        }

        $native = gettype($value);

        return match ($native) {
            'NULL' => self::Null,
            'boolean' => self::Bool,
            'integer' => self::Int,
            'double' => self::Float,
            default => self::from($native),
        };
    }

    /**
     * Return the exact class name of an object, or the canonical name of its non-object type.
     *
     * @return non-empty-string
     */
    public static function nameOf(mixed $value): string
    {
        if (is_object($value)) {
            return $value::class;
        }

        return self::of($value)->value;
    }
}
