# Componenta Types

Determine the actual runtime type of any PHP value, without coercion or inspecting its behavior. Requires PHP 8.5+; no runtime dependencies.

## Installation

```bash
composer require componenta/types
```

## Public API

```php
use Componenta\Types\ValueType;

ValueType::of(42);                       // ValueType::Int
ValueType::of('strlen');                 // ValueType::String
ValueType::of(static fn() => null);      // ValueType::Object
ValueType::nameOf(42);                   // 'int'
ValueType::of(new DateTime());           // ValueType::Object
ValueType::nameOf(new DateTime());       // 'DateTime'
ValueType::nameOf(static fn() => null);  // 'Closure'
```

`ValueType::of(mixed $value): ValueType` returns the mutually exclusive native runtime category of a value. `ValueType::nameOf(mixed $value): string` returns the canonical name for a non-object value and always returns the exact runtime class name for an object. To obtain the generic object category name instead, use `ValueType::of($value)->value`.

| Enum case | Canonical name |
| --- | --- |
| Null | null |
| Bool | bool |
| Int | int |
| Float | float |
| String | string |
| Array | array |
| Object | object |
| Resource | resource |
| ClosedResource | resource (closed) |
| Unknown | unknown type |

Unknown represents PHP's defensive native gettype() fallback, not an ordinary userland type. Closed resources remain distinct from open resources. Callable strings and arrays remain strings and arrays; closures, enum cases, invokable and iterable objects remain objects.

For objects, `nameOf()` returns the exact engine identifier (including anonymous class identifiers and the original declaration name when an alias was used). For diagnostic labels with resource subtypes or shortened anonymous class names, use PHP's get_debug_type().

Detection never invokes autoloaders, calls user code, converts values, or traverses arrays or iterables. Type membership, assertions, reflection of declarations and conversion are outside the package's scope.

## Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. `php tests/verify.php` provides a dependency-free comparison with native PHP type reporting.

The CI quality gates require 100% line coverage and at least 90% mutation score. No source lines are excluded from coverage.

MIT.
