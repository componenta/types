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
ValueType::expect('', 42, ValueType::Int, ValueType::Float); // ValueType::Int
ValueType::expect('', 42, ValueType::String, ValueType::Callable); // throws: Expected one of [string, callable], got int.
ValueType::expect('Unexpected %s.', 'strlen', ValueType::String); // ValueType::String
ValueType::expect('Unexpected %s.', 'strlen', ValueType::String, ValueType::Callable); // ValueType::Callable
ValueType::expect('Expected string, got %s.', 42, ValueType::String); // throws: Expected string, got int.
```

### Modes

of() and nameOf() accept an optional TypeMode argument (default: CallableFirst). expect() selects its mode automatically.

- CallableFirst: publicly callable values return ValueType::Callable before their underlying string, array or object category.
- Native: returns the underlying PHP category without checking callability or resolving the inspected value's possible class names.

### Methods

- of(mixed $value, TypeMode $mode = TypeMode::CallableFirst): ValueType — returns the category.
- nameOf(mixed $value, TypeMode $mode = TypeMode::CallableFirst): string — returns the category name for non-object values and always returns the exact runtime class name for objects, including callable objects.
- expect(string $message, mixed $value, ValueType $expected, ValueType ...$other): ValueType — returns the actual category if it matches any expected type.

expect() automatically uses CallableFirst if Callable occurs among the expected types, regardless of their order. Otherwise it uses Native and does not check callability or trigger class autoloading. Thus a function-name string satisfies a String-only expectation; if Callable and String are both expected, the result is Callable. The first expected type is required; any number of additional ValueType cases can follow. A non-empty positional list of cases can be unpacked with `...$types`; PHP's normal named-argument rules apply to associative keys. Duplicate cases are allowed. Named variadic arguments are interpreted as expected type values; their names do not affect matching. The value is classified once, without merging the expected types on the successful path. Missing required arguments raise ArgumentCountError and incompatible types raise TypeError under PHP's native signature.

The required first argument is the mismatch message. Each literal %s is substituted with the detected category name; other characters are retained as-is (this is not a general sprintf format). An empty string selects the default diagnostic, for example `Expected one of [string, callable], got int.` A non-empty message without %s is used verbatim (including whitespace and `0`). The inspected value's contents are never interpolated. A type mismatch raises InvalidArgumentException.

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

Open and closed handles share the `Resource` category. After `fclose($stream)`, `ValueType::of($stream)` and `ValueType::expect('', $stream, ValueType::Resource)` still return `ValueType::Resource`, and `ValueType::nameOf($stream)` returns `'resource'`. Use `is_resource($stream)` to check whether the handle is open.

Valid function names, static-method names, callable pairs, closures and invokable objects are classified as Callable. Non-callable strings, arrays and objects retain their original category. Context-dependent callable forms are checked from global scope, not the caller's or enum's private/protected scope.

For objects, `nameOf()` returns the exact engine identifier (including anonymous class identifiers and the original declaration name when an alias was used). For diagnostic labels with resource subtypes or shortened anonymous class names, use PHP's get_debug_type().

Loading the package's own declarations may still require an autoloader on first use, independently of the selected mode. Callable detection uses native `is_callable()` and can trigger class autoloading, including propagation of autoloader exceptions. Its result follows the PHP engine, including native warnings or deprecations for legacy partially supported callable representations; it is not a guarantee of successful direct invocation. It does not invoke the candidate, convert values or traverse iterables. Object class-name lookup in `nameOf()` does not perform callable detection. Only the simple category guard expect() is provided; reflection of declarations, class membership and conversion remain outside the package's scope.

## Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. `php tests/verify.php` provides a dependency-free comparison with native PHP type reporting, exhaustive ordered pairs and all non-empty subsets of expected categories, default, literal and templated mismatch messages, cold first-use autoload checks, and protection against namespace-local function shadowing.

The CI quality gates require 100% line coverage and at least 90% mutation score. No source lines are excluded from coverage. Only the two equivalent TrueToFalse mutations of the strict in_array() flags in expect() are excluded: the required type and variadic parameter admit only cases of the same enum, for which strict and loose equality have identical results. Other mutations on these lines remain enabled.

MIT.
