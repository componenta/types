<?php

declare(strict_types=1);

use Componenta\Types\BuiltinType as T;
use Componenta\Types\ClassName;
use Componenta\Types\Exception\InvalidTypeException;
use Componenta\Types\Exception\TypeExceptionInterface;
use Componenta\Types\Exception\TypeMismatchException;
use Componenta\Types\TypeAssert;
use Componenta\Types\TypeContext;
use Componenta\Types\TypeMatcher as M;
use Componenta\Types\TypeMatchMode as Mode;
use Componenta\Types\Tests\{A, B, Base, C, Child, Invokable, Kind, Marker, OnlyB};

require_once __DIR__ . '/Fixtures.php';

test('named builtins are independent native predicates', function (): void {
    $stream = fopen('php://memory', 'r+');
    $closed = fopen('php://memory', 'r+');
    fclose($closed);
    try {
        $values = [null, true, false, 0, 1, -1, 0.0, INF, NAN, 'strlen', '', '42', [], [Base::class, 'visible'],
            new stdClass(), new ArrayIterator([]), new Invokable(), static fn() => null, Kind::One, $stream, $closed];
        foreach ($values as $v) {
            $expected = [
                'array' => is_array($v), 'bool' => is_bool($v), 'callable' => is_callable($v),
                'false' => $v === false, 'float' => is_float($v), 'int' => is_int($v),
                'iterable' => is_iterable($v), 'mixed' => true, 'never' => false,
                'null' => $v === null, 'object' => is_object($v), 'resource' => is_resource($v),
                'string' => is_string($v), 'true' => $v === true, 'void' => false,
            ];
            foreach (T::cases() as $type) {
                expect(M::matches($v, $type))->toBe($expected[$type->value]);
                expect(M::matches($v, strtoupper($type->value)))->toBe($expected[$type->value]);
            }
        }
    } finally {
        fclose($stream);
    }
});

test('strict parameter mode widens int to float but never coerces', function (): void {
    expect(M::matches(1, T::Float))->toBeFalse()
        ->and(M::matches(1, T::Float, Mode::StrictParameter))->toBeTrue()
        ->and(M::matches('1', T::Float, Mode::StrictParameter))->toBeFalse()
        ->and(M::matches(1.0, T::Int, Mode::StrictParameter))->toBeFalse()
        ->and(M::matches(true, T::Int, Mode::StrictParameter))->toBeFalse();
});

test('class matches support aliases, inheritance, interfaces, enums and anonymous classes', function (): void {
    $object = new Child();
    $anon = new class implements A {};
    $alias = __NAMESPACE__ . 'ComponentaTypesTestAlias';
    class_alias(Child::class, $alias);
    expect(M::matches($object, A::class))->toBeTrue()
        ->and(M::matches($object, Base::class))->toBeTrue()
        ->and(M::matches($object, B::class))->toBeTrue()
        ->and(M::matches($object, $alias))->toBeTrue()
        ->and(M::matches($object, '\\' . strtolower(Child::class)))->toBeTrue()
        ->and(M::matches(Child::class, Child::class))->toBeFalse()
        ->and(M::matches(Kind::One, Kind::class))->toBeTrue()
        ->and(M::matches($anon, $anon::class))->toBeTrue()
        ->and(M::matches($object, OnlyB::class))->toBeFalse()
        ->and(M::matches($object, 'MissingClassForTypesTest'))->toBeFalse();
});

test('reflection supports nullable, union, intersection, DNF and named types', function (): void {
    $params = (new ReflectionMethod(Base::class, 'types'))->getParameters();
    $context = new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Child::class));
    expect(M::matches(new Child(), $params[0]->getType(), context: $context))->toBeTrue()
        ->and(M::matches(null, $params[1]->getType()))->toBeTrue()
        ->and(M::matches(new Base(), $params[1]->getType()))->toBeTrue()
        ->and(M::matches(new OnlyB(), $params[1]->getType()))->toBeFalse()
        ->and(M::matches(1, $params[2]->getType(), Mode::StrictParameter))->toBeTrue()
        ->and(M::matches([], $params[3]->getType()))->toBeTrue()
        ->and(M::matches('strlen', $params[4]->getType()))->toBeTrue();
    $dnf = $params[5]->getType();
    expect(M::matches(new Child(), $dnf))->toBeTrue()
        ->and(M::matches(new Base(), $dnf))->toBeFalse()
        ->and(M::matches(new OnlyB(), $dnf))->toBeFalse()
        ->and(M::matches(7, $dnf))->toBeTrue()
        ->and(M::matches(null, $dnf))->toBeTrue()
        ->and(M::matches('7', $dnf))->toBeFalse();
    $return = (new ReflectionMethod(Base::class, 'types'))->getReturnType();
    expect(M::matches(new Child(), $return, context: $context))->toBeTrue()
        ->and(M::matches(new Base(), $return, context: $context))->toBeFalse();
    $parent = (new ReflectionMethod(Child::class, 'parentType'))->getReturnType();
    expect(M::matches(new Base(), $parent, context: new TypeContext(new ReflectionClass(Child::class))))->toBeTrue();
});

test('callable visibility is checked in the effective scope', function (): void {
    $base = new TypeContext(new ReflectionClass(Base::class));
    $child = new TypeContext(new ReflectionClass(Child::class));
    $internal = new TypeContext(new ReflectionClass(DateTime::class));
    expect(M::matches([Base::class, 'hidden'], T::Callable))->toBeFalse()
        ->and(M::matches([Base::class, 'hidden'], T::Callable, context: $base))->toBeTrue()
        ->and(M::matches([Base::class, 'hidden'], T::Callable, context: $child))->toBeFalse()
        ->and(M::matches([Base::class, 'protectedMethod'], T::Callable, context: $child))->toBeTrue()
        ->and(M::matches([Base::class, 'protectedMethod'], T::Callable, context: $internal))->toBeFalse()
        ->and(M::matches([Base::class, 'visible'], T::Callable, context: $internal))->toBeTrue();
});

test('native union skips callable lookup for ordinary matches', function (): void {
    $type = (new ReflectionFunction(static function (string|callable $value): void {}))->getParameters()[0]->getType();
    $loads = [];
    $loader = static function (string $class) use (&$loads): void { $loads[] = $class; };
    spl_autoload_register($loader);
    try {
        expect(M::matches('MissingTypeForAutoload::run', $type))->toBeTrue()
            ->and(M::matches('MissingTypeForAutoload::run', 'string'))->toBeTrue()
            ->and(M::matches(new stdClass(), 'MissingTypeForAutoload'))->toBeFalse()
            ->and(ClassName::exists('MissingTypeForAutoload'))->toBeFalse()
            ->and($loads)->toBe([]);
        expect(ClassName::exists('MissingTypeForAutoload', true))->toBeFalse()
            ->and($loads)->toBe(['MissingTypeForAutoload']);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('named declaration helpers handle aliases and inheritance without accidental equality', function (): void {
    $alias = 'ComponentaTypesClassNameAlias';
    class_alias(Child::class, $alias);
    expect(ClassName::exists(Marker::class))->toBeTrue()
        ->and(ClassName::exists(A::class))->toBeTrue()
        ->and(ClassName::isClass(Kind::class))->toBeTrue()
        ->and(ClassName::isClass(A::class))->toBeFalse()
        ->and(ClassName::isInterface(A::class))->toBeTrue()
        ->and(ClassName::isInterface(Base::class))->toBeFalse()
        ->and(ClassName::isTrait(Marker::class))->toBeTrue()
        ->and(ClassName::isTrait(Base::class))->toBeFalse()
        ->and(ClassName::isEnum(Kind::class))->toBeTrue()
        ->and(ClassName::isEnum(Base::class))->toBeFalse()
        ->and(ClassName::canonical($alias))->toBe(Child::class)
        ->and(ClassName::canonical('NoSuchTypesClass'))->toBeNull()
        ->and(ClassName::equals('\\' . strtolower(Child::class), $alias))->toBeTrue()
        ->and(ClassName::equals(Base::class, Child::class))->toBeFalse()
        ->and(ClassName::equals('NoSuchTypesClass', 'NoSuchTypesClass'))->toBeFalse()
        ->and(ClassName::isSubclassOf(Child::class, Base::class))->toBeTrue()
        ->and(ClassName::isSubclassOf(Child::class, A::class))->toBeTrue()
        ->and(ClassName::isSubclassOf(C::class, A::class))->toBeTrue()
        ->and(ClassName::isSubclassOf(Base::class, Child::class))->toBeFalse()
        ->and(ClassName::isSubclassOf($alias, Child::class))->toBeFalse()
        ->and(ClassName::isSubclassOf('NoSuchTypesClass', Base::class))->toBeFalse()
        ->and(ClassName::isSubclassOf(Base::class, 'NoSuchTypesClass'))->toBeFalse();
});

test('logical composition has explicit empty and short-circuit semantics', function (): void {
    expect(M::matchesAny(1, [T::String, T::Int]))->toBeTrue()
        ->and(M::matchesAny(1, [T::String, T::Float]))->toBeFalse()
        ->and(M::matchesAny(1, []))->toBeFalse()
        ->and(M::matchesAll(new Child(), [A::class, B::class]))->toBeTrue()
        ->and(M::matchesAll(new Base(), [A::class, B::class]))->toBeFalse()
        ->and(M::matchesAll(null, []))->toBeTrue()
        ->and(M::matchesAny(1, [T::Int, 'int|string']))->toBeTrue()
        ->and(M::matchesAll(1, [T::String, 'int|string']))->toBeFalse();
});

test('invalid type descriptions and missing context are distinct from mismatches', function (): void {
    foreach (['', '?int', 'int|string', 'A&B', 'list<int>', 'self', 'parent', 'static'] as $name) {
        expect(fn() => M::matches(null, $name))->toThrow(InvalidTypeException::class);
    }
    $context = new TypeContext(new ReflectionClass(Base::class));
    expect(fn() => M::matches(new Base(), 'parent', context: $context))->toThrow(InvalidTypeException::class)
        ->and(fn() => M::matches(new Base(), 'static', context: $context))->toThrow(InvalidTypeException::class)
        ->and(fn() => new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(OnlyB::class)))->toThrow(InvalidTypeException::class)
        ->and(fn() => new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Marker::class)))->toThrow(InvalidTypeException::class)
        ->and(fn() => $context->resolve('int'))->toThrow(InvalidTypeException::class);
});

test('assertions do not convert or expose value contents', function (): void {
    TypeAssert::matches('strlen', T::String);
    TypeAssert::instanceOf(new Child(), A::class);
    TypeAssert::notNull(false);
    expect(fn() => TypeAssert::matches('secret-token', T::Int))
        ->toThrow(TypeMismatchException::class, 'Expected int, got string.');
    try {
        TypeAssert::matches('secret-token', 'int');
        test()->fail('Expected TypeExceptionInterface.');
    } catch (TypeExceptionInterface $error) {
        expect($error)->toBeInstanceOf(TypeMismatchException::class)
            ->and($error->getMessage())->toBe('Expected int, got string.');
    }
    expect(fn() => TypeAssert::instanceOf(new OnlyB(), A::class))->toThrow(TypeMismatchException::class);
    expect(fn() => TypeAssert::notNull(null))->toThrow(TypeMismatchException::class);
    expect(fn() => TypeAssert::matches(null, '?int'))->toThrow(InvalidTypeException::class);
});

test('strict parameter mode agrees with PHP for representative native declarations', function (): void {
    $functions = [
        static function (int $v): void {},
        static function (float $v): void {},
        static function (string $v): void {},
        static function (bool $v): void {},
        static function (?A $v): void {},
        static function (A&B $v): void {},
        static function ((A&B)|int|null $v): void {},
        static function (array|callable $v): void {},
        static function (iterable $v): void {},
    ];
    $values = [null, true, false, 0, 0.0, 1.5, '1', 'strlen', [], [Base::class, 'visible'], new Base(), new Child(),
        new OnlyB(), new ArrayIterator([]), new Invokable(), static fn() => null];
    foreach ($functions as $function) {
        $type = (new ReflectionFunction($function))->getParameters()[0]->getType();
        foreach ($values as $value) {
            try {
                $function($value);
                $accepted = true;
            } catch (TypeError) {
                $accepted = false;
            }
            expect(M::matches($value, $type, Mode::StrictParameter))->toBe($accepted);
        }
    }
});


test('reflection scope is snapshotted and traits must use the consuming class', function (): void {
    $declaring = new ReflectionClass(Child::class);
    $called = new ReflectionClass(Child::class);
    $context = new TypeContext($declaring, $called);
    $declaring->__construct(DateTime::class);
    $called->__construct(OnlyB::class);
    expect($context->declaringClass)->toBe(Child::class)
        ->and($context->calledClass)->toBe(Child::class)
        ->and($context->callableScope)->toBe(Child::class)
        ->and($context->resolve('parent'))->toBe(Base::class)
        ->and(M::matches(new Child(), 'static', context: $context))->toBeTrue();
    expect(fn() => new TypeContext(new ReflectionClass(Marker::class)))->toThrow(InvalidTypeException::class);
    $customReflection = new class(Base::class) extends ReflectionClass {
        public function getName(): string { throw new RuntimeException('An override must not be called.'); }
    };
    expect(new TypeContext($customReflection)->declaringClass)->toBe(Base::class);
    $uninitialized = new class extends ReflectionClass {
        public function __construct() {}
    };
    expect(fn() => new TypeContext($uninitialized))->toThrow(InvalidTypeException::class, 'The reflection scope must be initialized.');
    expect(new TypeContext(new ReflectionObject(new Child()))->declaringClass)->toBe(Child::class);
});

test('unsupported reflection types are rejected', function (): void {
    $type = new class extends ReflectionType {
        public function allowsNull(): bool { return false; }
        public function __toString(): string { return 'unsupported'; }
    };
    expect(fn() => M::matches(null, $type))->toThrow(InvalidTypeException::class, 'Unsupported reflection type: ' . $type::class);
});

test('global callable checks cannot see matcher internals or leak a prior scope', function (): void {
    $scope = new TypeContext(new ReflectionClass(Base::class));
    expect(M::matches([M::class, 'named'], T::Callable))->toBeFalse()
        ->and(M::matches([Base::class, 'hidden'], T::Callable, context: $scope))->toBeTrue()
        ->and(M::matches([Base::class, 'hidden'], T::Callable))->toBeFalse()
        ->and(M::matches([Base::class, 'visible'], T::Callable))->toBeTrue();
});

test('unmatched union with callable checks the callable alternative', function (): void {
    $type = (new ReflectionFunction(static function (int|callable $v): void {}))->getParameters()[0]->getType();
    expect(M::matches('strlen', $type))->toBeTrue()
        ->and(M::matches([Base::class, 'visible'], $type))->toBeTrue()
        ->and(M::matches('MissingCallableForTypesTest', $type))->toBeFalse()
        ->and(M::matches(null, $type))->toBeFalse();
});


test('static context requires a called class rather than an interface', function (): void {
    expect(fn() => new TypeContext(new ReflectionClass(A::class), new ReflectionClass(A::class)))
        ->toThrow(InvalidTypeException::class);
    $context = new TypeContext(new ReflectionClass(A::class), new ReflectionClass(Child::class));
    expect(M::matches(new Child(), 'static', context: $context))->toBeTrue()
        ->and(M::matches(new Base(), 'static', context: $context))->toBeFalse();
});


test('malformed aliases are not accepted as named type descriptors', function (): void {
    class_alias(Base::class, 'TypesTest|MalformedAlias');
    expect(class_exists('TypesTest|MalformedAlias', false))->toBeTrue();
    expect(fn() => M::matches(new Base(), 'TypesTest|MalformedAlias'))->toThrow(InvalidTypeException::class);
    $anonymous = new class {};
    $malformedAlias = "Fake@anonymous\0TypesTest";
    class_alias($anonymous::class, $malformedAlias);
    expect(fn() => M::matches($anonymous, $malformedAlias))->toThrow(InvalidTypeException::class);
    expect(M::matches($anonymous, $anonymous::class))->toBeTrue()
        ->and(M::matches($anonymous, '\\' . $anonymous::class))->toBeTrue();
});

test('class name lookup can explicitly load each declaration kind', function (): void {
    $aliases = [
        'TypesAutoloadClass' => Base::class,
        'TypesAutoloadInterface' => A::class,
        'TypesAutoloadTrait' => Marker::class,
        'TypesAutoloadEnum' => Kind::class,
    ];
    $loads = [];
    $loader = static function (string $name) use ($aliases, &$loads): void {
        $loads[] = $name;
        if (isset($aliases[$name])) {
            class_alias($aliases[$name], $name);
        }
    };
    spl_autoload_register($loader);
    try {
        expect(ClassName::isClass('TypesAutoloadClass'))->toBeFalse()
            ->and(ClassName::isInterface('TypesAutoloadInterface'))->toBeFalse()
            ->and(ClassName::isTrait('TypesAutoloadTrait'))->toBeFalse()
            ->and(ClassName::isEnum('TypesAutoloadEnum'))->toBeFalse()
            ->and($loads)->toBe([]);
        expect(ClassName::isClass('TypesAutoloadClass', true))->toBeTrue()
            ->and(ClassName::isInterface('TypesAutoloadInterface', true))->toBeTrue()
            ->and(ClassName::isTrait('TypesAutoloadTrait', true))->toBeTrue()
            ->and(ClassName::isEnum('TypesAutoloadEnum', true))->toBeTrue()
            ->and($loads)->toBe(array_keys($aliases));
        expect(ClassName::canonical('TypesAutoloadClass'))->toBe(Base::class)
            ->and(ClassName::canonical('TypesAutoloadInterface'))->toBe(A::class)
            ->and(ClassName::canonical('TypesAutoloadTrait'))->toBe(Marker::class)
            ->and(ClassName::canonical('TypesAutoloadEnum'))->toBe(Kind::class);
    } finally {
        spl_autoload_unregister($loader);
    }
});


test('contextual names resolve with precise scope and diagnostics', function (): void {
    $scope = new TypeContext(new ReflectionClass(Child::class), new ReflectionClass(Child::class));
    expect($scope->resolve('self'))->toBe(Child::class)
        ->and(M::matches(new Child(), 'SELF', context: $scope))->toBeTrue()
        ->and(M::matches(new Base(), 'self', context: $scope))->toBeFalse()
        ->and(M::matches(new Base(), 'parent', context: $scope))->toBeTrue()
        ->and(M::matches(new OnlyB(), 'parent', context: $scope))->toBeFalse();
    foreach (['self', 'parent', 'static'] as $name) {
        expect(fn() => M::matches(new Child(), $name))
            ->toThrow(InvalidTypeException::class, $name . ' requires a type context.');
    }
    $type = (new ReflectionFunction(static function (int|string $value): void {}))->getParameters()[0]->getType();
    expect(fn() => TypeAssert::matches(false, $type))
        ->toThrow(TypeMismatchException::class, 'Expected string|int, got bool.');
});

test('canonical identity and inheritance do not autoload by default', function (): void {
    $loads = [];
    $aliases = [
        'TypesIdentityBase' => Base::class,
        'TypesIdentityChild' => Child::class,
        'TypesIdentityInterface' => A::class,
    ];
    $loader = static function (string $name) use (&$loads, $aliases): void {
        $loads[] = $name;
        if (isset($aliases[$name])) {
            class_alias($aliases[$name], $name);
        }
    };
    spl_autoload_register($loader);
    try {
        expect(ClassName::canonical('TypesIdentityBase'))->toBeNull()
            ->and(ClassName::equals('TypesIdentityChild', Child::class))->toBeFalse()
            ->and(ClassName::equals(Base::class, 'TypesIdentityBase'))->toBeFalse()
            ->and(ClassName::isSubclassOf('TypesIdentityChild', Base::class))->toBeFalse()
            ->and(ClassName::isSubclassOf(Child::class, 'TypesIdentityBase'))->toBeFalse()
            ->and($loads)->toBe([]);
        expect(ClassName::equals(Child::class, 'TypesIdentityChild', true))->toBeTrue()
            ->and(ClassName::isSubclassOf('TypesIdentityChild', 'TypesIdentityBase', true))->toBeTrue()
            ->and(ClassName::canonical('TypesIdentityInterface', true))->toBe(A::class)
            ->and($loads)->toBe(['TypesIdentityChild', 'TypesIdentityBase', 'TypesIdentityInterface']);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('unknown anonymous descriptors are rejected without autoload', function (): void {
    $loads = [];
    $loader = static function (string $class) use (&$loads): void { $loads[] = $class; };
    spl_autoload_register($loader);
    try {
        expect(fn() => M::matches(new Base(), "Missing@anonymous\0Types"))
            ->toThrow(InvalidTypeException::class, 'Expected a single named type.');
        expect($loads)->toBe([]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('logical composition preserves order and ignores array keys', function (): void {
    expect(M::matchesAny(1, ['first' => T::String, 'second' => T::Int]))->toBeTrue()
        ->and(M::matchesAll(new Child(), [2 => A::class, 7 => B::class]))->toBeTrue();
});


test('native reflection does not confuse declarations with runtime predicate names', function (): void {
    require_once __DIR__ . '/ResourceFixture.php';
    $function = static function (\resource $value): void {};
    $type = (new ReflectionFunction($function))->getParameters()[0]->getType();
    expect($type->isBuiltin())->toBeFalse()
        ->and($type->getName())->toBe('resource');
    $stream = fopen('php://memory', 'r+');
    try {
        expect(M::matches(new \resource(), $type))->toBeTrue()
            ->and(M::matches($stream, $type))->toBeFalse()
            ->and(M::matches(new \resource(), '\resource'))->toBeTrue()
            ->and(M::matches(new \resource(), T::Resource))->toBeFalse()
            ->and(M::matches($stream, 'resource'))->toBeTrue();
        $union = (new ReflectionFunction(static function (\resource|int|null $v): void {}))->getParameters()[0]->getType();
        expect(M::matches(new \resource(), $union))->toBeTrue()
            ->and(M::matches($stream, $union))->toBeFalse()
            ->and(M::matches(3, $union))->toBeTrue()
            ->and(M::matches(null, $union))->toBeTrue();
    } finally {
        fclose($stream);
    }
});

test('userland subclasses of native reflection types cannot forge or recurse through descriptors', function (): void {
    $named = new class extends ReflectionNamedType {
        public function allowsNull(): bool { throw new RuntimeException('Unexpected virtual method call.'); }
        public function getName(): string { throw new RuntimeException('Unexpected virtual method call.'); }
    };
    $union = new class extends ReflectionUnionType {
        public function getTypes(): array { return [$this]; }
    };
    $intersection = new class extends ReflectionIntersectionType {
        public function getTypes(): array { return [$this]; }
    };
    foreach ([$named, $union, $intersection] as $type) {
        expect(fn() => M::matches(null, $type))
            ->toThrow(InvalidTypeException::class, 'Unsupported reflection type: ' . $type::class);
    }
});

test('late-static callable checking preserves both declaring visibility and called class', function (): void {
    $scope = new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Child::class));
    $base = new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Base::class));
    $type = (new ReflectionMethod(Base::class, 'acceptCallable'))->getParameters()[0]->getType();
    // Deprecated contextual callable forms are still checked by the PHP engine.
    // The test observes them rather than converting or invoking the callables.
    $deprecations = [];
    set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
        $deprecations[] = $message;
        return true;
    }, E_DEPRECATED);
    try {
        $values = [
            'static::childOnly', 'self::childOnly', 'STATIC::childOnly',
            ['static', 'childOnly'], [Child::class, 'static::childOnly'],
            [Base::class, 'static::childOnly'], [new Child(), 'static::childOnly'],
            ['static', 'hidden'], ['static', 'childPrivate'], [Base::class, 'hidden'],
            [Child::class, 'visible'], 'strlen', static fn() => null, null,
        ];
        foreach ($values as $value) {
            expect(M::matches($value, $type, Mode::StrictParameter, $scope))->toBe(Child::nativeCallable($value));
            expect(M::matches($value, $type, Mode::StrictParameter, $base))->toBe(Base::nativeCallable($value));
        }
    } finally {
        restore_error_handler();
    }
    expect($deprecations)->not->toBeEmpty();
});

test('late-static forwarding does not convert an interface to the declaring class', function (): void {
    $scope = new TypeContext(new ReflectionClass(A::class), new ReflectionClass(Child::class));
    expect(M::matches([Child::class, 'childOnly'], T::Callable, context: $scope))->toBeTrue()
        ->and(M::matches([Base::class, 'hidden'], T::Callable, context: $scope))->toBeFalse();
});


test('instance callable checking models an explicit receiver without calling it', function (): void {
    $receiver = new Child();
    $context = new TypeContext(new ReflectionClass(Base::class), receiver: $receiver);
    $explicit = new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Child::class), $receiver);
    $staticContext = new TypeContext(new ReflectionClass(Base::class), new ReflectionClass(Child::class));
    expect($context->calledClass)->toBe(Child::class)
        ->and($context->receiver)->toBe($receiver)
        ->and($explicit->calledClass)->toBe(Child::class)
        ->and(M::matches($receiver, 'static', context: $context))->toBeTrue();
    set_error_handler(static fn(): bool => true, E_DEPRECATED);
    try {
        $values = [
            'self::instancePublic', 'self::instancePrivate', 'static::childInstance',
            [Base::class, 'instancePublic'], [Base::class, 'instancePrivate'],
            [Child::class, 'childInstance'], [$receiver, 'instancePrivate'],
            [$receiver, 'childInstance'], [Base::class, 'visible'], 'strlen', null,
        ];
        foreach ($values as $value) {
            expect(M::matches($value, T::Callable, context: $context))->toBe($receiver->nativeInstanceCallable($value));
        }
        expect(M::matches('self::instancePrivate', T::Callable, context: $context))->toBeTrue()
            ->and(M::matches('self::instancePrivate', T::Callable, context: $staticContext))->toBeFalse();
    } finally {
        restore_error_handler();
    }
});

test('receiver context rejects incompatible or contradictory scopes', function (): void {
    $declaration = new ReflectionClass(Base::class);
    expect(fn() => new TypeContext($declaration, receiver: new OnlyB()))
        ->toThrow(InvalidTypeException::class, 'Receiver must be compatible with the declaring class.');
    expect(fn() => new TypeContext($declaration, $declaration, new Child()))
        ->toThrow(InvalidTypeException::class, 'Called class must equal the receiver class.');
    $interface = new TypeContext(new ReflectionClass(A::class), receiver: new Child());
    expect($interface->calledClass)->toBe(Child::class);
    $internal = new TypeContext(new ReflectionClass(DateTime::class), receiver: new DateTime());
    expect(M::matches([Base::class, 'hidden'], T::Callable, context: $internal))->toBeFalse();
});

test('native self and parent types retain declaration identity', function (): void {
    $context = new TypeContext(new ReflectionClass(Base::class));
    $self = (new ReflectionMethod(Base::class, 'types'))->getParameters()[0]->getType();
    expect(M::matches(new Child(), $self, context: $context))->toBeTrue()
        ->and(M::matches(new OnlyB(), $self, context: $context))->toBeFalse();
    // PHP 8.5 can resolve self and parent to class names before reflection.
    if ($self->getName() === 'self') {
        expect(fn() => M::matches(new Child(), $self))->toThrow(InvalidTypeException::class);
    } else {
        expect($self->getName())->toBe(Base::class)
            ->and(M::matches(new Child(), $self))->toBeTrue()
            ->and(M::matches(new OnlyB(), $self))->toBeFalse();
    }
    $parent = (new ReflectionMethod(Child::class, 'parentType'))->getReturnType();
    expect(M::matches(new Base(), $parent, context: new TypeContext(new ReflectionClass(Child::class))))->toBeTrue()
        ->and(M::matches(new OnlyB(), $parent, context: new TypeContext(new ReflectionClass(Child::class))))->toBeFalse();
    if ($parent->getName() === 'parent') {
        expect(fn() => M::matches(new Base(), $parent))->toThrow(InvalidTypeException::class);
    } else {
        expect($parent->getName())->toBe(Base::class)
            ->and(M::matches(new Base(), $parent))->toBeTrue()
            ->and(M::matches(new OnlyB(), $parent))->toBeFalse();
    }
});


test('global callable matching agrees with native parameters for magic methods and malformed pairs', function (): void {
    $magic = new class {
        public function __call(string $name, array $arguments): never { throw new RuntimeException('Unexpected invocation.'); }
        public static function __callStatic(string $name, array $arguments): never { throw new RuntimeException('Unexpected invocation.'); }
        public function __invoke(): never { throw new RuntimeException('Unexpected invocation.'); }
    };
    $native = static function (callable $value): void {};
    $type = (new ReflectionFunction($native))->getParameters()[0]->getType();
    $values = [
        $magic, [$magic, 'unknown'], [$magic::class, 'unknown'], $magic::class . '::unknown',
        static fn() => throw new RuntimeException('Unexpected invocation.'),
        [], ['strlen'], ['strlen', 'extra'], [1 => 'visible', 0 => Base::class],
        ['class' => Base::class, 'method' => 'visible'], [0 => Base::class, 2 => 'visible'],
        [Base::class, 'visible', 'extra'], [null, 'visible'], [Base::class, null],
        [Base::class, 12], [new stdClass(), 'unknown'], [Child::class, 'instancePublic'],
        [new Child(), 'instancePublic'], [Base::class, 'hidden'],
    ];
    foreach ($values as $value) {
        try {
            $native($value);
            $accepted = true;
        } catch (TypeError) {
            $accepted = false;
        }
        expect(M::matches($value, $type))->toBe($accepted)
            ->and(M::matches($value, T::Callable))->toBe($accepted);
    }
});

test('callable lookup propagates autoloader exceptions without invoking the candidate', function (): void {
    $loads = [];
    $failure = new RuntimeException('autoload failure');
    $loader = static function (string $class) use (&$loads, $failure): void {
        $loads[] = $class;
        if ($class === 'TypesFailingCallable') {
            throw $failure;
        }
    };
    spl_autoload_register($loader);
    try {
        expect(M::matches('TypesFailingCallable::run', T::String))->toBeTrue()
            ->and($loads)->toBe([]);
        try {
            M::matches('TypesFailingCallable::run', T::Callable);
            test()->fail('Expected autoload failure.');
        } catch (RuntimeException $error) {
            expect($error)->toBe($failure);
        }
        expect($loads)->toBe(['TypesFailingCallable']);
    } finally {
        spl_autoload_unregister($loader);
    }
});
