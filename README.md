# Componenta Types

Determine the runtime category of any PHP value, giving callable precedence, without converting or invoking the value. Requires PHP 8.5+; no runtime dependencies.

## Installation

```bash
composer require componenta/types
```

## Public API

```php
use Componenta\Types\ValueType;

ValueType::of(42);                       // ValueType::Int
ValueType::of('strlen');                 // ValueType::Callable
ValueType::of(static fn() => null);      // ValueType::Callable
ValueType::nameOf(42);                   // 'int'
ValueType::nameOf('strlen');             // 'callable'
ValueType::of(new DateTime());           // ValueType::Object
ValueType::nameOf(new DateTime());       // 'DateTime'
ValueType::nameOf(static fn() => null);  // 'Closure'
```

`ValueType::of(mixed $value): ValueType` returns a single runtime category. Values for which PHP's `is_callable()` succeeds in global scope return `ValueType::Callable` before their underlying string, array or object category is considered. `ValueType::nameOf(mixed $value): string` returns the canonical name for a non-object value and always returns the exact runtime class name for an object. For non-object callables, `nameOf()` returns `callable`; for callable objects it returns the exact class name, just as for non-callable objects.

| Enum case | Canonical name |
| --- | --- |
| Null | null |
| Bool | bool |
| Int | int |
| Float | float |
| String | string |
| Array | array |
| Object | object |
| Callable | callable |
| Resource | resource |
| ClosedResource | resource (closed) |
| Unknown | unknown type |

Unknown represents PHP's defensive native gettype() fallback, not an ordinary userland type. Closed resources remain distinct from open resources. Valid function names, static-method names, callable pairs, closures and invokable objects are classified as Callable. Non-callable strings, arrays and objects retain their original category. Context-dependent callable forms are checked from global scope, not the caller's or enum's private/protected scope.

For objects, `nameOf()` returns the exact engine identifier (including anonymous class identifiers and the original declaration name when an alias was used). For diagnostic labels with resource subtypes or shortened anonymous class names, use PHP's get_debug_type().

Callable detection uses native `is_callable()` and can trigger class autoloading, including propagation of autoloader exceptions. It does not invoke the candidate, convert values or traverse iterables. Object class-name lookup in `nameOf()` does not perform callable detection. Type assertions, reflection of declarations and conversion remain outside the package's scope.

## Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. `php tests/verify.php` provides a dependency-free comparison with native PHP type reporting.

The CI quality gates require 100% line coverage and at least 90% mutation score. No source lines are excluded from coverage.

MIT.
