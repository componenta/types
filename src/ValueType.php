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
    case Resource = 'resource';
    case ClosedResource = 'resource (closed)';
    case Unknown = 'unknown type';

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
     *
     * @param self|non-empty-list<self> $expected
     * @param self|string ...$otherOrMessage Additional expected types and, optionally, one final message.
     *        Every literal %s in the message is replaced with the actual category name.
     *        The message can also be supplied as the named argument message.
     * @throws InvalidArgumentException If the arguments are malformed or no type matches.
     */
    public static function expect(
        mixed $value,
        self|array $expected,
        self|string ...$otherOrMessage,
    ): self {
        $types = $expected instanceof self ? [$expected] : self::validateExpected($expected);
        $message = null;

        foreach ($otherOrMessage as $key => $argument) {
            if ($message !== null) {
                throw new InvalidArgumentException('The mismatch message must be the final argument.');
            }

            if (\is_string($key) && ($key !== 'message' || !\is_string($argument))) {
                throw new InvalidArgumentException('Only the mismatch message may be passed as a named variadic argument.');
            }

            if ($argument instanceof self) {
                $types[] = $argument;
            } else {
                $message = $argument;
            }
        }

        $mode = \in_array(self::Callable, $types, true) ? TypeMode::CallableFirst : TypeMode::Native;
        $actual = self::of($value, $mode);

        if (\in_array($actual, $types, true)) {
            return $actual;
        }

        throw new InvalidArgumentException($message === null
            ? \sprintf(
                'Expected one of [%s], got %s.',
                \implode(', ', \array_map(static fn(self $type): string => $type->value, $types)),
                $actual->value,
            )
            : \str_replace('%s', $actual->value, $message),
        );
    }

    /**
     * Validate the entire list before inspecting the value, and snapshot its entries.
     *
     * @param array<array-key, mixed> $expected
     * @return non-empty-list<self>
     * @throws InvalidArgumentException
     */
    private static function validateExpected(array $expected): array
    {
        if ($expected === [] || !\array_is_list($expected)) {
            throw new InvalidArgumentException('Expected types must be a non-empty list of ValueType cases.');
        }

        return \array_map(static function (mixed $type): self {
            if (!$type instanceof self) {
                throw new InvalidArgumentException('Each expected type must be a ValueType case.');
            }

            return $type;
        }, $expected);
    }
}
