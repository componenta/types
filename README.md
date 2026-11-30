# Componenta Types

Dependency-free runtime type predicates and assertions for PHP 8.5+. No value conversion and no PHPDoc type parser.

## Installation

`composer require componenta/types`

## Public API

| API | Responsibility |
| --- | --- |
| `BuiltinType` | Native value predicates, including overlapping predicates such as callable and iterable. |
| `TypeMatcher::matches($value, $type, $mode = Exact, $context = null): bool` | Matches an enum, one named type, or a native ReflectionType. |
| `TypeMatcher::matchesAny($value, $types, $mode = Exact, $context = null): bool` | Ordered short-circuit disjunction; empty list is false. |
| `TypeMatcher::matchesAll($value, $types, $mode = Exact, $context = null): bool` | Ordered short-circuit conjunction; empty list is true. |
| `TypeAssert::matches($value, $type, $mode = Exact, $context = null): void` | Throws TypeMismatchException when the predicate fails. |
| `TypeAssert::instanceOf($value, $class): void` | Generic class-string assertion for static analysers. |
| `TypeAssert::notNull($value): void` | Rejects null. |
| `TypeContext` | Effective declaring class, optional called class and optional instance receiver. |
| `ClassName` | Declaration existence, kind, canonical name, identity and strict inheritance. |

### Semantics

- Exact means strict predicates: an integer is not a float, a numeric string is not an integer. StrictParameter also permits int for float; it does not convert the value, model weak scalar coercion, or guarantee that an arbitrary PHP invocation succeeds.
- A value may match multiple independent predicates: a function-name string is both string and callable; callable arrays are arrays and callables; invokable objects remain objects.
- Built-in names are case-insensitive. Named classes and interfaces use PHP instanceof, including aliases. A missing named class does not match; malformed named syntax raises InvalidTypeException if reached. A loaded anonymous class name is also supported. A non-builtin native ReflectionNamedType always denotes a class/interface (including a class named resource), whereas the string resource denotes the runtime predicate; use \\resource for the class in a string descriptor. Only engine-produced ReflectionType objects are supported; user-defined reflection subclasses are rejected.
- For union/intersection/nullable/DNF use native ReflectionType. For dynamically supplied alternatives use arrays of individual type descriptors with matchesAny/matchesAll (keys are ignored). Composite strings such as int|string and ?int are not parsed. A null ReflectionType is not a descriptor; handle untyped declarations explicitly.
- String descriptors self and parent require an effective declaring scope; static additionally requires the late-static called class. PHP 8.5 may already resolve self and parent in native ReflectionType descriptors, in which case their concrete declaration names are used without a context. TypeContext snapshots native scope names, bypasses userland ReflectionClass overrides and never retains mutable ReflectionClass objects. For traits supply the effective consuming class. Pass receiver: $object to model an instance method frame; the called class is inferred from that receiver (or must exactly agree if supplied separately). Only an explicitly provided receiver is retained; the context does not freeze the receiver's state. For example, use the method's declaring class and the actual called class, not simply the object's class for both.
- Callable checks use PHP visibility in the supplied userland scope and the actual called class for late-static binding (explicitly supplied or inferred from the receiver), or global visibility if no userland scope exists. Without a receiver, the frame is static: no implicit $this is available. Contextual callable forms (self::, parent::, static::) follow the engine, including native deprecations. Internal-class scope is not emulated. Callable inspection may invoke autoloaders and propagate their exceptions; it does not invoke the callable. Ordinary native union branches are checked before callable branches to avoid unnecessary lookups. Ordered explicit lists short-circuit as supplied.
- Resource means an open PHP resource, not a closed resource. Never and void match no value. PHPDoc refinements, generic types, coercion, and validation rules are outside scope.
- ClassName methods default to no autoload. Pass true explicitly to enable autoload. isClass includes enums, following class_exists. equals resolves available declarations and aliases, rather than comparing arbitrary strings; unknown names are not equal. isSubclassOf excludes the same declaration.
- InvalidTypeException denotes an unsupported/malformed type descriptor or missing/incompatible scope. TypeMismatchException denotes a failed assertion. Both implement TypeExceptionInterface. Error messages do not include the inspected value's contents. Native errors and autoloader exceptions are not swallowed.

### Development

Run `composer install`, then `composer test`, `composer analyse`, `composer coverage`, `composer mutate`, and `composer bench`. Coverage and mutation testing require a coverage driver. Benchmarks use preconstructed reflection descriptors and dynamic values, covering primitive, class, union, intersection and scoped callable matching. CI disables Xdebug instrumentation for benchmarks. `php tests/verify.php` runs an independent native differential smoke check without Composer dependencies. Quality gates target 100% line coverage and at least 90% mutation score. Only the three intentionally inaccessible constructors of static-only utilities are excluded from line coverage; no executable public behavior is excluded.

MIT.
