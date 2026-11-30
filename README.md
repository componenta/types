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
ValueType::expect('Expected a number, got %s.', 42, ValueType::Int, ValueType::Float); // ValueType::Int
ValueType::expect('Unexpected %s.', 'strlen', ValueType::String); // ValueType::String
ValueType::expect('Unexpected %s.', 'strlen', ValueType::String, ValueType::Callable); // ValueType::Callable
ValueType::expect('Expected string, got %s.', 42, ValueType::String); // throws: Expected string, got int.
```

### Modes

of() and nameOf() accept an optional TypeMode argument (default: CallableFirst). expect() selects its mode automatically.

- CallableFirst: publicly callable values return ValueType::Callable before their underlying string, array or object category.
- Native: returns the underlying PHP category without checking callability or triggering class autoloading.

### Methods

- of(mixed $value, TypeMode $mode = TypeMode::CallableFirst): ValueType — returns the category.
- nameOf(mixed $value, TypeMode $mode = TypeMode::CallableFirst): string — returns the category name for non-object values and always returns the exact runtime class name for objects, including callable objects.
- expect(string $message, mixed $value, ValueType ...$expected): ValueType — returns the actual category if it matches any expected type.

expect() automatically uses CallableFirst if Callable occurs among the expected types, regardless of their order. Otherwise it uses Native and does not check callability or trigger class autoloading. Thus a function-name string satisfies a String-only expectation; if Callable and String are both expected, the result is Callable. Supply at least one ValueType case as a variadic argument; arrays can be unpacked with ...$types. Duplicate cases are allowed. The value is classified once. An empty type sequence raises InvalidArgumentException before classification; invalid argument types are rejected by PHP's native signature.

The required first argument is the mismatch message. Each literal %s is substituted with the detected category name; other characters are retained as-is (this is not a general sprintf format). A message without %s, including an empty string, is used verbatim. The inspected value's contents are never interpolated. A type mismatch raises InvalidArgumentException with the supplied message. An empty expected sequence always has its own diagnostic.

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

Callable detection uses native `is_callable()` and can trigger class autoloading, including propagation of autoloader exceptions. Its result follows the PHP engine, including native warnings or deprecations for legacy partially supported callable representations; it is not a guarantee of successful direct invocation. It does not invoke the candidate, convert values or traverse iterables. Object class-name lookup in `nameOf()` does not perform callable detection. Only the simple category guard expect() is provided; reflection of declarations, class membership and conversion remain outside the package's scope.

## Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. `php tests/verify.php` provides a dependency-free comparison with native PHP type reporting, exhaustive ordered pairs of expected categories, literal and templated mismatch messages, and protection against namespace-local function shadowing.

The CI quality gates require 100% line coverage and at least 90% mutation score. No source lines are excluded from coverage. Only the two equivalent TrueToFalse mutations of the strict in_array() flags in expect() are excluded: the variadic parameter admits only cases of the same enum, for which strict and loose equality have identical results. Other mutations on these lines remain enabled.

MIT.
