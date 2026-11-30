<?php

declare(strict_types=1);

namespace Componenta\Types;

use Closure;
use Componenta\Types\Exception\InvalidTypeException;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/** Pure predicates except for callable lookup and any user autoloaders it invokes. */
final class TypeMatcher
{
    /** @var (Closure(mixed): bool)|null */
    private static ?Closure $globalCheck = null;

    /** @codeCoverageIgnore Static-only utility; the constructor is intentionally inaccessible. */
    private function __construct() {}

    /**
     * Named strings are built-in names, class/interface names or contextual names.
     * Use native ReflectionType for composite syntax, or matchesAny/matchesAll.
     * @throws InvalidTypeException
     */
    public static function matches(
        mixed $value,
        BuiltinType|string|ReflectionType $type,
        TypeMatchMode $mode = TypeMatchMode::Exact,
        ?TypeContext $context = null,
    ): bool {
        if ($type instanceof BuiltinType) {
            return self::builtin($value, $type, $mode, $context);
        }

        if (is_string($type)) {
            return self::named($value, $type, $mode, $context);
        }

        // Only engine-produced type descriptors are supported. Userland reflection
        // subclasses can lie about their names or expose cyclic type graphs.
        if ($type::class === ReflectionNamedType::class) {
            if ($value === null && $type->allowsNull()) {
                return true;
            }

            $name = $type->getName();
            if ($type->isBuiltin() || in_array($name, ['self', 'parent', 'static'], true)) {
                return self::named($value, $name, $mode, $context);
            }

            // A non-builtin reflection name is a declaration, not a string
            // predicate: PHP permits e.g. a class named \resource.
            return is_object($value) && $value instanceof $name;
        }

        if ($type::class === ReflectionUnionType::class) {
            $callable = false;
            foreach ($type->getTypes() as $member) {
                // A matching ordinary member needs no callable lookup/autoload.
                if ($member instanceof ReflectionNamedType && $member->getName() === 'callable') {
                    $callable = true;
                    continue;
                }
                if (self::matches($value, $member, $mode, $context)) {
                    return true;
                }
            }

            return $callable && self::builtin($value, BuiltinType::Callable, $mode, $context);
        }

        if ($type::class === ReflectionIntersectionType::class) {
            return self::matchesAll($value, $type->getTypes(), $mode, $context);
        }

        throw new InvalidTypeException('Unsupported reflection type: ' . $type::class);
    }

    /**
     * Logical disjunction; empty input is false. Evaluated in supplied order; keys are ignored.
     * @param array<array-key, BuiltinType|string|ReflectionType> $types
     * @throws InvalidTypeException
     */
    public static function matchesAny(
        mixed $value,
        array $types,
        TypeMatchMode $mode = TypeMatchMode::Exact,
        ?TypeContext $context = null,
    ): bool {
        foreach ($types as $type) {
            if (self::matches($value, $type, $mode, $context)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Logical conjunction; empty input is true. Evaluated in supplied order; keys are ignored.
     * @param array<array-key, BuiltinType|string|ReflectionType> $types
     * @throws InvalidTypeException
     */
    public static function matchesAll(
        mixed $value,
        array $types,
        TypeMatchMode $mode = TypeMatchMode::Exact,
        ?TypeContext $context = null,
    ): bool {
        foreach ($types as $type) {
            if (!self::matches($value, $type, $mode, $context)) {
                return false;
            }
        }

        return true;
    }

    private static function named(
        mixed $value,
        string $name,
        TypeMatchMode $mode,
        ?TypeContext $context,
    ): bool {
        $keyword = strtolower($name);
        $builtin = BuiltinType::tryFrom($keyword);
        if ($builtin !== null) {
            return self::builtin($value, $builtin, $mode, $context);
        }

        if (in_array($keyword, ['self', 'parent', 'static'], true)) {
            if ($context === null) {
                throw new InvalidTypeException($keyword . ' requires a type context.');
            }
            $name = $context->resolve($keyword);
        } else {
            // Validate named syntax, but allow already-loaded anonymous class names.
            $unqualified = str_starts_with($name, '\\') ? substr($name, 1) : $name;
            foreach (explode('\\', $unqualified) as $segment) {
                if (preg_match('~\A[a-zA-Z_\x80-\xff][a-zA-Z_0-9\x80-\xff]*\z~D', $segment) !== 1) {
                    if (str_contains($unqualified, "@anonymous\0") && class_exists($name, false)) {
                        $reflection = new ReflectionClass($name);
                        if ($reflection->isAnonymous() && strcasecmp($unqualified, $reflection->getName()) === 0) {
                            break;
                        }
                    }
                    throw new InvalidTypeException('Expected a single named type.');
                }
            }
        }

        return is_object($value) && $value instanceof $name;
    }

    private static function builtin(
        mixed $value,
        BuiltinType $type,
        TypeMatchMode $mode,
        ?TypeContext $context,
    ): bool {
        return match ($type) {
            BuiltinType::Array => is_array($value),
            BuiltinType::Bool => is_bool($value),
            BuiltinType::Callable => self::callable($value, $context),
            BuiltinType::False => $value === false,
            BuiltinType::Float => is_float($value)
                || ($mode === TypeMatchMode::StrictParameter && is_int($value)),
            BuiltinType::Int => is_int($value),
            BuiltinType::Iterable => is_iterable($value),
            BuiltinType::Mixed => true,
            BuiltinType::Never, BuiltinType::Void => false,
            BuiltinType::Null => $value === null,
            BuiltinType::Object => is_object($value),
            BuiltinType::Resource => is_resource($value),
            BuiltinType::String => is_string($value),
            BuiltinType::True => $value === true,
        };
    }

    private static function callable(mixed $value, ?TypeContext $context): bool
    {
        if ($value instanceof Closure) {
            return true;
        }

        $scope = $context?->callableScope;
        if ($scope === null) {
            // A single global checker avoids repeated binding and accidental access
            // to TypeMatcher's private methods. No user scope is cached.
            self::$globalCheck ??= Closure::bind(static fn(mixed $candidate): bool => is_callable($candidate), null, null);

            return (self::$globalCheck)($value);
        }

        // TypeContext snapshots a loaded, user-defined scope; binding cannot fail.
        // An explicitly supplied receiver models the instance frame, including $this.
        if ($context->receiver !== null) {
            $check = Closure::bind(fn(mixed $candidate): bool => is_callable($candidate), $context->receiver, $scope);

            return $check($value);
        }

        $check = Closure::bind(static fn(mixed $candidate): bool => is_callable($candidate), null, $scope);

        $calledClass = $context->calledClass;
        if ($calledClass === null || $calledClass === $scope) {
            return $check($value);
        }

        // A forwarding call preserves the declaring scope's private/protected
        // visibility and supplies the actual called class to static:: callables.
        $forward = Closure::bind(
            static fn(Closure $checker, mixed $candidate): bool => forward_static_call($checker, $candidate) === true,
            null,
            $calledClass,
        );

        return $forward($check, $value);
    }
}
