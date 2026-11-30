<?php

declare(strict_types=1);

namespace Componenta\Types;

/**
 * The mutually exclusive runtime categories returned by PHP's native gettype().
 *
 * Unlike BuiltinType predicates, these describe what a value actually is,
 * not what it can be used as.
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
    case Resource = 'resource';
    case ClosedResource = 'resource (closed)';
    case Unknown = 'unknown type';

    /** Determine the actual runtime type without inspecting the value's behavior. */
    public static function of(mixed $value): self
    {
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
     * Return a canonical type name, optionally retaining an object's exact class.
     *
     * @return non-empty-string
     */
    public static function nameOf(mixed $value, bool $objectAsClass = false): string
    {
        if ($objectAsClass && is_object($value)) {
            return $value::class;
        }

        return self::of($value)->value;
    }
}
