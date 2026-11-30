<?php

declare(strict_types=1);

namespace Componenta\Types;

use ReflectionClass;

/** Named declaration inspection. Autoload is opt-in. */
final class ClassName
{
    /** @codeCoverageIgnore Static-only utility; the constructor is intentionally inaccessible. */
    private function __construct() {}

    /** Includes classes, interfaces, traits and enums. */
    public static function exists(string $name, bool $autoload = false): bool
    {
        return class_exists($name, $autoload)
            || interface_exists($name, false)
            || trait_exists($name, false);
    }

    /** Matches PHP class_exists(), including enums. */
    public static function isClass(string $name, bool $autoload = false): bool
    {
        return class_exists($name, $autoload);
    }

    public static function isInterface(string $name, bool $autoload = false): bool
    {
        return interface_exists($name, $autoload);
    }

    public static function isTrait(string $name, bool $autoload = false): bool
    {
        return trait_exists($name, $autoload);
    }

    public static function isEnum(string $name, bool $autoload = false): bool
    {
        return enum_exists($name, $autoload);
    }

    /**
     * Returns the declared name, including for aliases; null if unavailable.
     * @return class-string|null
     */
    public static function canonical(string $name, bool $autoload = false): ?string
    {
        if (!self::exists($name, $autoload)) {
            return null;
        }

        /** @var class-string $name */
        return new ReflectionClass($name)->getName();
    }

    /** True only when both names designate the same available declaration. */
    public static function equals(string $left, string $right, bool $autoload = false): bool
    {
        $left = self::canonical($left, $autoload);
        return $left !== null && $left === self::canonical($right, $autoload);
    }

    /** Strict inheritance/implementation relation; identical declarations are excluded. */
    public static function isSubclassOf(string $name, string $parent, bool $autoload = false): bool
    {
        $name = self::canonical($name, $autoload);
        $parent = self::canonical($parent, $autoload);

        return $name !== null && $parent !== null && is_subclass_of($name, $parent, true);
    }
}
