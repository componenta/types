# Componenta Types

Determine the runtime category of any PHP value, with configurable callable precedence, without converting or invoking the value. Requires PHP 8.5+; no runtime dependencies.

## Installation

```bash
composer require componenta/types
```

## Public API

```php
use Componenta\Types\TypeMode;
use Componenta\Types\ValueType;

ValueType::of(42);                       // ValueType::Int
ValueType::of('strlen');                 // ValueType::Callable
ValueType::of('strlen', TypeMode::Native); // ValueType::String
ValueType::of(static fn() => null);      // ValueType::Callable
ValueType::nameOf(42);                   // 'int'
ValueType::nameOf('strlen');             // 'callable'
ValueType::nameOf('strlen', TypeMode::Native); // 'string'
ValueType::of(new DateTime());           // ValueType::Object
ValueType::nameOf(new DateTime());       // 'DateTime'
ValueType::nameOf(static fn() => null);  // 'Closure'
ValueType::expect(42, [ValueType::Int, ValueType::Float]); // ValueType::Int
```

### Modes

All three methods accept an optional TypeMode argument (default: CallableFirst).

- CallableFirst: publicly callable values return ValueType::Callable before their underlying string, array or object category.
- Native: returns the underlying PHP category without checking callability or triggering class autoloading.

### Methods

- of(mixed $value, TypeMode $mode = TypeMode::CallableFirst): ValueType — returns the category.
- nameOf(mixed $value, TypeMode $mode = TypeMode::CallableFirst): string — returns the category name for non-object values and always returns the exact runtime class name for objects, including callable objects.
- expect(mixed $value, ValueType|array $expected, TypeMode $mode = TypeMode::CallableFirst): ValueType — returns the actual category if it matches the supplied case or any case in the supplied non-empty list.

expect() uses exactly the same category semantics as of(). For example, a function-name string matches Callable in CallableFirst mode and String in Native mode. Arrays of expected types must be non-empty lists containing only ValueType cases; duplicates are allowed. The entire list is validated and snapshotted before the value is inspected. A malformed list or a mismatch raises the standard InvalidArgumentException. Mismatch messages contain only the expected and detected categories, not the value contents. The value is classified once. A Native-mode expectation of Callable cannot succeed.

### Categories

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

Callable detection uses native `is_callable()` and can trigger class autoloading, including propagation of autoloader exceptions. It does not invoke the candidate, convert values or traverse iterables. Object class-name lookup in `nameOf()` does not perform callable detection. Only the simple category guard expect() is provided; reflection of declarations, class membership and conversion remain outside the package's scope.

## Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. `php tests/verify.php` provides a dependency-free comparison with native PHP type reporting.

The CI quality gates require 100% line coverage and at least 90% mutation score. No source lines are excluded from coverage.

MIT.
