<?php

declare(strict_types=1);

use Componenta\Types\TypeMode;
use Componenta\Types\ValueType;

test('actual runtime types are mutually exclusive and canonical', function (): void {
    $stream = fopen('php://memory', 'r+');
    $closed = fopen('php://memory', 'r+');
    fclose($closed);
    $anonymous = new class {};
    $values = [
        [null, ValueType::Null, 'null'],
        [false, ValueType::Bool, 'bool'],
        [true, ValueType::Bool, 'bool'],
        [0, ValueType::Int, 'int'],
        [PHP_INT_MIN, ValueType::Int, 'int'],
        [PHP_INT_MAX, ValueType::Int, 'int'],
        [0.0, ValueType::Float, 'float'],
        [-0.0, ValueType::Float, 'float'],
        [NAN, ValueType::Float, 'float'],
        [INF, ValueType::Float, 'float'],
        [-INF, ValueType::Float, 'float'],
        ['', ValueType::String, 'string'],
        ['42', ValueType::String, 'string'],
        ['strlen', ValueType::Callable, 'callable'],
        ["\0\xff", ValueType::String, 'string'],
        [[], ValueType::Array, 'array'],
        [[DateTime::class, 'createFromFormat'], ValueType::Callable, 'callable'],
        [new stdClass(), ValueType::Object, 'object'],
        [new DateTime(), ValueType::Object, 'object'],
        [new ArrayIterator([]), ValueType::Object, 'object'],
        [$anonymous, ValueType::Object, 'object'],
        [static fn() => null, ValueType::Callable, 'callable'],
        [$stream, ValueType::Resource, 'resource'],
        [$closed, ValueType::Resource, 'resource'],
    ];

    try {
        foreach ($values as [$value, $expected, $name]) {
            $native = match (true) {
                is_string($value) => ValueType::String,
                is_array($value) => ValueType::Array,
                is_object($value) => ValueType::Object,
                default => $expected,
            };

            expect(ValueType::of($value))->toBe($expected)
                ->and(ValueType::of($value, TypeMode::CallableFirst))->toBe($expected)
                ->and(ValueType::of($value, TypeMode::Native))->toBe($native)
                ->and($expected->value)->toBe($name)
                ->and(ValueType::nameOf($value))->toBe(is_object($value) ? get_class($value) : $name)
                ->and(ValueType::nameOf($value, TypeMode::Native))->toBe(is_object($value) ? get_class($value) : $native->value);
        }
    } finally {
        fclose($stream);
    }
});

enum ValueTypeFixture { case One; }

test('class names identify the actual object declaration', function (): void {
    $anonymous = new class {};
    $alias = 'ComponentaValueTypeAlias';
    class_alias(stdClass::class, $alias);
    $objects = [new $alias(), new DateTimeImmutable(), $anonymous, ValueTypeFixture::One, static fn() => null];
    foreach ($objects as $object) {
        expect(ValueType::of($object))->toBe($object instanceof Closure ? ValueType::Callable : ValueType::Object)
            ->and(ValueType::nameOf($object))->toBe(get_class($object));
    }
});

test('callable detection does not invoke candidates or traverse objects', function (): void {
    $object = new class implements IteratorAggregate {
        public function __invoke(): never { throw new RuntimeException('Unexpected invocation.'); }
        public function __toString(): string { throw new RuntimeException('Unexpected conversion.'); }
        public function __call(string $method, array $arguments): never { throw new RuntimeException('Unexpected method invocation.'); }
        public function getIterator(): Traversable { throw new RuntimeException('Unexpected traversal.'); }
    };
    $generator = (static function (): Generator {
        throw new RuntimeException('Unexpected generator execution.');
        yield;
    })();

    expect(ValueType::of([$object, 'missing']))->toBe(ValueType::Callable)
        ->and(ValueType::of($object))->toBe(ValueType::Callable)
        ->and(ValueType::nameOf($object))->toBe($object::class)
        ->and(ValueType::of($generator))->toBe(ValueType::Object)
        ->and(ValueType::of(static fn() => throw new RuntimeException('Unexpected closure invocation.')))
        ->toBe(ValueType::Callable);
});

test('callable detection follows public native PHP visibility', function (): void {
    $fixture = new class {
        public function run(): void {}
        private function hidden(): void {}
        protected function protectedMethod(): void {}
        public static function staticRun(): void {}
        private static function staticHidden(): void {}
    };
    $values = [
        [$fixture, 'run'], [$fixture, 'hidden'], [$fixture, 'protectedMethod'],
        [$fixture::class, 'staticRun'], [$fixture::class, 'staticHidden'],
        $fixture::class . '::staticRun', $fixture::class . '::run',
        'strlen', 'STRLEN', 'missing_value_type_function',
        [], ['strlen'], ['strlen', 'extra'], [null, 'run'],
        [ValueType::class, 'of'], ValueType::class . '::nameOf',
    ];
    foreach ($values as $value) {
        $callable = is_callable($value);
        $expected = $callable ? ValueType::Callable : (is_array($value) ? ValueType::Array : ValueType::String);
        expect(ValueType::of($value))->toBe($expected)
            ->and(ValueType::nameOf($value))->toBe($expected->value);
    }
});

test('contextual forms do not acquire the enum scope or emit deprecations', function (): void {
    $values = ['self::of', 'static::of', 'parent::of', ['self', 'of'], ['static', 'nameOf'], ['parent', 'of']];
    set_error_handler(static function (int $level, string $message): never {
        throw new RuntimeException($message);
    }, E_DEPRECATED);
    try {
        foreach ($values as $value) {
            $expected = is_array($value) ? ValueType::Array : ValueType::String;
            expect(ValueType::of($value))->toBe($expected)
                ->and(ValueType::nameOf($value))->toBe($expected->value);
        }
    } finally {
        restore_error_handler();
    }
});

test('class autoload is permitted when checking callable values', function (): void {
    $class = 'ComponentaValueTypeLazyCallable';
    $missing = 'ComponentaValueTypeMissingCallable';
    $failure = 'ComponentaValueTypeFailingCallable';
    $loads = [];
    $error = new RuntimeException('Autoload failure.');
    $loader = static function (string $name) use ($class, $failure, $error, &$loads): void {
        $loads[] = $name;
        if ($name === $class) {
            class_alias(DateTime::class, $class);
        }
        if ($name === $failure) {
            throw $error;
        }
    };
    spl_autoload_register($loader);
    try {
        expect(ValueType::of($class))->toBe(ValueType::String)
            ->and($loads)->toBe([])
            ->and(ValueType::of($class . '::createFromFormat'))->toBe(ValueType::Callable)
            ->and($loads)->toBe([$class])
            ->and(ValueType::of([$class, 'createFromFormat']))->toBe(ValueType::Callable)
            ->and(ValueType::of($missing . '::run'))->toBe(ValueType::String)
            ->and($loads)->toBe([$class, $missing]);
        try {
            ValueType::of($failure . '::run');
            test()->fail('Expected autoload failure.');
        } catch (RuntimeException $caught) {
            expect($caught)->toBe($error);
        }
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('closing a handle preserves the resource category for every reference', function (): void {
    $resource = fopen('php://temp', 'w+');
    $copy = $resource;
    try {
        expect(is_resource($resource))->toBeTrue()
            ->and(ValueType::of($resource))->toBe(ValueType::Resource);
    } finally {
        fclose($resource);
    }

    expect(is_resource($copy))->toBeFalse()
        ->and(ValueType::of($resource))->toBe(ValueType::Resource)
        ->and(ValueType::of($copy))->toBe(ValueType::Resource)
        ->and(ValueType::nameOf($copy))->toBe('resource');
});


test('recursive arrays and references are classified without traversal', function (): void {
    $value = [];
    $value['self'] = &$value;

    expect(ValueType::of($value))->toBe(ValueType::Array)
        ->and(ValueType::nameOf($value))->toBe('array');

    $ref = &$value;
    $value = 7;

    expect(ValueType::of($ref))->toBe(ValueType::Int);
    $ref = '7';
    expect(ValueType::of($value))->toBe(ValueType::String);
});

test('native enum cases and canonical names remain stable', function (): void {
    expect(array_column(ValueType::cases(), 'value', 'name'))->toBe([
        'Null' => 'null',
        'Bool' => 'bool',
        'Int' => 'int',
        'Float' => 'float',
        'String' => 'string',
        'Array' => 'array',
        'Object' => 'object',
        'Callable' => 'callable',
        'Resource' => 'resource',
    ]);
});

test('PHP diagnostic labels are not category names', function (): void {
    foreach (['resource (closed)', 'unknown type'] as $label) {
        expect(ValueType::tryFrom($label))->toBeNull()
            ->and(ValueType::of($label))->toBe(ValueType::String);
    }
});


test('nameOf requires one value and always identifies object classes', function (): void {
    $method = new ReflectionMethod(ValueType::class, 'nameOf');

    expect($method->getNumberOfParameters())->toBe(2)
        ->and($method->getNumberOfRequiredParameters())->toBe(1)
        ->and($method->getParameters()[1]->getDefaultValue())->toBe(TypeMode::CallableFirst)
        ->and(ValueType::nameOf(new stdClass()))->toBe(stdClass::class)
        ->and(ValueType::nameOf(static fn() => null))->toBe(Closure::class)
        ->and(ValueType::nameOf(ValueType::Object))->toBe(ValueType::class);
});


test('native mode never resolves callable names or triggers autoload', function (): void {
    $class = 'ComponentaTypesNativeModeUnknown';
    $object = new class {
        public function __invoke(): never { throw new RuntimeException('Candidate invoked.'); }
    };
    $loader = static function (string $name): never {
        throw new RuntimeException('Unexpected autoload: ' . $name);
    };
    spl_autoload_register($loader);
    try {
        expect(ValueType::of($class . '::run', TypeMode::Native))->toBe(ValueType::String)
            ->and(ValueType::of([$class, 'run'], TypeMode::Native))->toBe(ValueType::Array)
            ->and(ValueType::of($object, TypeMode::Native))->toBe(ValueType::Object)
            ->and(ValueType::of($object))->toBe(ValueType::Callable)
            ->and(ValueType::nameOf($class . '::run', TypeMode::Native))->toBe('string')
            ->and(ValueType::nameOf([$class, 'run'], TypeMode::Native))->toBe('array')
            ->and(ValueType::nameOf($object, TypeMode::Native))->toBe($object::class)
            ->and(ValueType::nameOf($object))->toBe($object::class)
            ->and(ValueType::expect('Unexpected %s.', [$class, 'run'], ValueType::Array))->toBe(ValueType::Array);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect returns the matched category with one or more expected types', function (): void {
    $message = 'Unexpected %s.';
    $closure = static fn() => null;

    expect(ValueType::expect($message, 42, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect($message, 42, ValueType::Float, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect($message, 1.0, ValueType::Int, ValueType::Float))->toBe(ValueType::Float)
        ->and(ValueType::expect($message, null, ValueType::Null))->toBe(ValueType::Null)
        ->and(ValueType::expect($message, false, ValueType::Bool, ValueType::Bool))->toBe(ValueType::Bool)
        ->and(ValueType::expect($message, 42, ValueType::String, ValueType::Float, ValueType::Int, ValueType::Null))->toBe(ValueType::Int)
        ->and(ValueType::expect($message, $closure, ValueType::Object))->toBe(ValueType::Object);
});

test('expect infers callable precedence exclusively from every expected type', function (): void {
    $message = 'Unexpected %s.';
    $closure = static fn() => null;
    $invokable = new class {
        public function __invoke(): never { throw new RuntimeException('Candidate invoked.'); }
    };
    $pair = [DateTime::class, 'createFromFormat'];

    foreach ([
        ['strlen', ValueType::String],
        [$pair, ValueType::Array],
        [$closure, ValueType::Object],
        [$invokable, ValueType::Object],
    ] as [$value, $native]) {
        expect(ValueType::expect($message, $value, $native))->toBe($native)
            ->and(ValueType::expect($message, $value, $native, ValueType::Int))->toBe($native)
            ->and(ValueType::expect($message, $value, ValueType::Callable))->toBe(ValueType::Callable)
            ->and(ValueType::expect($message, $value, $native, ValueType::Callable))->toBe(ValueType::Callable)
            ->and(ValueType::expect($message, $value, ValueType::Callable, $native))->toBe(ValueType::Callable)
            ->and(ValueType::expect($message, $value, $native, ValueType::Int, ValueType::Callable))->toBe(ValueType::Callable);
    }

    expect(ValueType::expect($message, 'not_a_known_function_123', ValueType::Callable, ValueType::String))->toBe(ValueType::String)
        ->and(ValueType::expect($message, [], ValueType::Callable, ValueType::Array))->toBe(ValueType::Array)
        ->and(ValueType::expect($message, new stdClass(), ValueType::Callable, ValueType::Object))->toBe(ValueType::Object);
});

test('expect uses the default or supplied message and only interpolates category names', function (): void {
    $secret = 'secret-token-do-not-log';
    $cases = [
        [$secret, [ValueType::Int], 'Expected int, got %s.', 'Expected int, got string.'],
        [42, [ValueType::Float, ValueType::String], 'Invalid type: %s (%s).', 'Invalid type: int (int).'],
        [static fn() => null, [ValueType::Int], 'Received %s.', 'Received object.'],
        ['strlen', [ValueType::Array], 'Received %s.', 'Received string.'],
        ['strlen', [ValueType::Int], 'Received %s.', 'Received string.'],
        [42, [ValueType::Callable], 'Callback required; got %s.', 'Callback required; got int.'],
        [false, [ValueType::String], '', 'Expected one of [string], got bool.'],
        [false, [ValueType::Int, ValueType::Float, ValueType::Callable], '', 'Expected one of [int, float, callable], got bool.'],
        ['strlen', [ValueType::Int], '', 'Expected one of [int], got string.'],
        ['strlen', [ValueType::Int, ValueType::Array], '', 'Expected one of [int, array], got string.'],
        [$secret, [ValueType::Int, ValueType::Int], '', 'Expected one of [int, int], got string.'],
        [false, [ValueType::String], '0', '0'],
        [false, [ValueType::String], ' ', ' '],
        [$secret, [ValueType::Int], 'Invalid argument.', 'Invalid argument.'],
        [42, [ValueType::String], '100% invalid: %s; %d remains literal.', '100% invalid: int; %d remains literal.'],
    ];

    foreach ($cases as [$value, $expected, $message, $formatted]) {
        try {
            ValueType::expect($message, $value, ...$expected);
            test()->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $error) {
            expect($error::class)->toBe(InvalidArgumentException::class)
                ->and($error->getMessage())->toBe($formatted)
                ->and($error->getMessage())->not->toContain($secret);
        }
    }

    expect(ValueType::expect('Unused %s', 42, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect('', 42, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect('', 'strlen', ValueType::String, ValueType::Callable))->toBe(ValueType::Callable);
});

test('expect requires a first expected type before inspecting the value', function (): void {
    $class = 'ComponentaTypesEmptyExpected';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        expect(fn() => ValueType::expect('Unused %s', $class . '::run'))
            ->toThrow(ArgumentCountError::class);
        expect(fn() => ValueType::expect('Unused %s', 42, ...[]))
            ->toThrow(ArgumentCountError::class);
        expect(fn() => ValueType::expect(message: '', value: $class . '::run', other: ValueType::Callable))
            ->toThrow(ArgumentCountError::class);
        expect($loads)->toBe([]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect skips autoload in native mode and classifies only once in callable mode', function (): void {
    $class = 'ComponentaTypesExpectWithoutCallable';
    $candidate = $class . '::run';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        expect(ValueType::expect('Unexpected %s.', $candidate, ValueType::String))->toBe(ValueType::String)
            ->and(ValueType::expect('Unexpected %s.', [$class, 'run'], ValueType::Int, ValueType::Array))->toBe(ValueType::Array);
        expect(fn() => ValueType::expect('Unexpected %s.', $candidate, ValueType::Int))
            ->toThrow(InvalidArgumentException::class, 'Unexpected string.');
        expect($loads)->toBe([]);

        expect(ValueType::expect('Unexpected %s.', $candidate, ValueType::String, ValueType::Int, ValueType::Callable))->toBe(ValueType::String)
            ->and($loads)->toBe([$class]);

        $loads = [];
        expect(fn() => ValueType::expect('Received %s.', $candidate, ValueType::Int, ValueType::Callable))
            ->toThrow(InvalidArgumentException::class, 'Received string.');
        expect($loads)->toBe([$class]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect snapshots unpacked referenced arguments before autoload', function (): void {
    $name = 'ComponentaTypesExpectMissing';
    $expected = ValueType::String;
    $message = 'Received %s.';
    $list = [&$expected, ValueType::Callable];
    $loads = [];
    $loader = static function (string $class) use (&$expected, &$message, &$loads): void {
        $loads[] = $class;
        $expected = ValueType::Object;
        $message = 'Changed.';
    };
    spl_autoload_register($loader);
    try {
        expect(ValueType::expect($message, $name . '::run', ...$list))->toBe(ValueType::String)
            ->and($loads)->toBe([$name])
            ->and($expected)->toBe(ValueType::Object);

        $message = 'Received %s.';
        $loads = [];
        expect(fn() => ValueType::expect($message, $name . '::run', ...$list))
            ->toThrow(InvalidArgumentException::class, 'Received string.');
        expect($loads)->toBe([$name]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect accepts unpacked type arguments and named parameters', function (): void {
    $types = [ValueType::Float, ValueType::Int];
    expect(ValueType::expect('Received %s.', 42, ...$types))->toBe(ValueType::Int)
        ->and(ValueType::expect('Received %s.', 'strlen', ValueType::Array, ...[ValueType::String, ValueType::Callable]))
        ->toBe(ValueType::Callable)
        ->and(ValueType::expect(message: 'Received %s.', value: 42, expected: ValueType::Int))
        ->toBe(ValueType::Int)
        ->and(ValueType::expect(message: '', value: 42, expected: ValueType::Float, other: ValueType::Int))
        ->toBe(ValueType::Int);

    expect(fn() => ValueType::expect('Received %s.', false, ...$types))
        ->toThrow(InvalidArgumentException::class, 'Received bool.');
});

test('expect rejects invalid argument types using the native signature', function (): void {
    expect(fn() => ValueType::expect(null, 42, ValueType::Int))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect('Message', 42, 'int'))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect('Message', 42, ValueType::Int, null))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect('Message', 42, ValueType::Int, 1))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect('Message', 42, ValueType::Int, TypeMode::Native))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect('Message', 42, [ValueType::Int]))->toThrow(TypeError::class);
});

test('expect has three required parameters followed by typed variadic cases', function (): void {
    $method = new ReflectionMethod(ValueType::class, 'expect');
    [$message, $value, $expected, $other] = $method->getParameters();
    expect($method->getNumberOfParameters())->toBe(4)
        ->and($method->getNumberOfRequiredParameters())->toBe(3)
        ->and($message->getName())->toBe('message')
        ->and((string) $message->getType())->toBe('string')
        ->and($value->getName())->toBe('value')
        ->and((string) $value->getType())->toBe('mixed')
        ->and($expected->getName())->toBe('expected')
        ->and($expected->isVariadic())->toBeFalse()
        ->and((string) $expected->getType())->toBeIn(['self', ValueType::class])
        ->and($other->getName())->toBe('other')
        ->and($other->isVariadic())->toBeTrue()
        ->and((string) $other->getType())->toBeIn(['self', ValueType::class]);
});


test('expect accepts named variadic cases and preserves their supplied order in diagnostics', function (): void {
    expect(ValueType::expect(message: '', value: 'strlen', expected: ValueType::String, callback: ValueType::Callable))
        ->toBe(ValueType::Callable);
    expect(ValueType::expect('', 42, ValueType::Float, ...['numeric' => ValueType::Int, 'fallback' => ValueType::Null]))
        ->toBe(ValueType::Int);

    expect(fn() => ValueType::expect('', false, ValueType::String, ...['numeric' => ValueType::Int, 'callback' => ValueType::Callable]))
        ->toThrow(InvalidArgumentException::class, 'Expected one of [string, int, callable], got bool.');
});

test('expect propagates autoloader exceptions unchanged and permits reentrant classification', function (): void {
    $class = 'ComponentaTypesReentrantCallable';
    $failure = new LogicException('Loader failed.');
    $loads = [];
    $loader = static function (string $name) use ($class, $failure, &$loads): void {
        if ($name !== $class) {
            return;
        }

        $loads[] = $name;
        // A callable lookup may run another lookup while the first is active.
        expect(ValueType::expect('', 'strlen', ValueType::Callable))->toBe(ValueType::Callable)
            ->and(ValueType::expect('', 42, ValueType::Int))->toBe(ValueType::Int);

        throw $failure;
    };

    spl_autoload_register($loader);
    try {
        try {
            ValueType::expect('', $class . '::run', ValueType::String, ValueType::Callable);
            test()->fail('Expected autoloader exception.');
        } catch (LogicException $caught) {
            expect($caught)->toBe($failure);
        }

        expect($loads)->toBe([$class])
            ->and(ValueType::expect('', $class . '::run', ValueType::String))->toBe(ValueType::String)
            ->and($loads)->toBe([$class]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect accepts open and closed handles as resources', function (): void {
    $resource = fopen('php://temp', 'w+');
    try {
        expect(ValueType::expect('', $resource, ValueType::Resource))->toBe(ValueType::Resource);
    } finally {
        fclose($resource);
    }

    expect(ValueType::expect('', $resource, ValueType::Resource))->toBe(ValueType::Resource)
        ->and(ValueType::expect('', $resource, ValueType::Callable, ValueType::Resource))->toBe(ValueType::Resource);
    expect(fn() => ValueType::expect('', $resource, ValueType::Object))
        ->toThrow(InvalidArgumentException::class, 'Expected one of [object], got resource.');
});


test('caller visibility never leaks into callable detection but an exported closure remains callable', function (): void {
    $fixture = new class {
        private function hidden(): never { throw new RuntimeException('Candidate invoked.'); }
        protected static function hiddenStatic(): never { throw new RuntimeException('Candidate invoked.'); }

        public function inspect(): array
        {
            $instancePair = [$this, 'hidden'];
            $staticPair = [self::class, 'hiddenStatic'];
            $closure = $this->hidden(...);
            $staticClosure = self::hiddenStatic(...);

            return [
                is_callable($instancePair),
                is_callable($staticPair),
                ValueType::of($instancePair),
                ValueType::of($staticPair),
                ValueType::expect('', $instancePair, ValueType::Callable, ValueType::Array),
                ValueType::expect('', $staticPair, ValueType::Callable, ValueType::Array),
                ValueType::of($closure),
                ValueType::of($staticClosure),
                ValueType::nameOf($closure),
                ValueType::of($closure, TypeMode::Native),
            ];
        }
    };

    expect($fixture->inspect())->toBe([
        true, true,
        ValueType::Array, ValueType::Array,
        ValueType::Array, ValueType::Array,
        ValueType::Callable, ValueType::Callable,
        Closure::class, ValueType::Object,
    ]);
});

abstract class ComponentaTypesAuditAbstract
{
    public static function concrete(): never { throw new RuntimeException('Candidate invoked.'); }
    abstract public static function abstractMethod(): void;
}

interface ComponentaTypesAuditInterface
{
    public static function abstractMethod(): void;
}

final class ComponentaTypesAuditConcrete extends ComponentaTypesAuditAbstract implements ComponentaTypesAuditInterface
{
    public static function abstractMethod(): never { throw new RuntimeException('Candidate invoked.'); }
    public function instanceMethod(): never { throw new RuntimeException('Candidate invoked.'); }
}

final class ComponentaTypesAuditMagic
{
    public static function __callStatic(string $name, array $arguments): never
    {
        throw new RuntimeException('Magic method invoked.');
    }
}

test('abstract, magic, inherited and malformed callable representations follow native public semantics', function (): void {
    $fixture = new ComponentaTypesAuditConcrete();
    $values = [
        [ComponentaTypesAuditAbstract::class . '::concrete', ValueType::Callable, ValueType::String],
        [[ComponentaTypesAuditAbstract::class, 'abstractMethod'], ValueType::Array, ValueType::Array],
        [[ComponentaTypesAuditInterface::class, 'abstractMethod'], ValueType::Array, ValueType::Array],
        [[ComponentaTypesAuditConcrete::class, 'abstractMethod'], ValueType::Callable, ValueType::Array],
        [[ComponentaTypesAuditConcrete::class, 'concrete'], ValueType::Callable, ValueType::Array],
        [[ComponentaTypesAuditConcrete::class, 'instanceMethod'], ValueType::Array, ValueType::Array],
        [[$fixture, 'instanceMethod'], ValueType::Callable, ValueType::Array],
        [[1 => 'instanceMethod', 0 => $fixture], ValueType::Callable, ValueType::Array],
        [[0 => $fixture, 2 => 'instanceMethod'], ValueType::Array, ValueType::Array],
        [[$fixture, 'instanceMethod', null], ValueType::Array, ValueType::Array],
        [[ComponentaTypesAuditMagic::class, 'unknown'], ValueType::Callable, ValueType::Array],
        [ComponentaTypesAuditMagic::class . '::unknown', ValueType::Callable, ValueType::String],
        ['\\' . strtolower(ComponentaTypesAuditConcrete::class) . '::CONCRETE', ValueType::Callable, ValueType::String],
    ];

    foreach ($values as [$value, $expected, $native]) {
        expect(ValueType::of($value))->toBe($expected)
            ->and(ValueType::of($value, TypeMode::Native))->toBe($native)
            ->and(ValueType::nameOf($value))->toBe($expected->value)
            ->and(ValueType::expect('', $value, $native, ValueType::Callable))->toBe($expected);
    }
});

test('callable detection does not cache negative results across declarations', function (): void {
    $name = 'componenta_types_audit_late_function';
    expect(function_exists($name))->toBeFalse()
        ->and(ValueType::of($name))->toBe(ValueType::String)
        ->and(ValueType::expect('', $name, ValueType::Callable, ValueType::String))->toBe(ValueType::String);

    function componenta_types_audit_late_function(): never
    {
        throw new RuntimeException('Candidate invoked.');
    }

    expect(ValueType::of($name))->toBe(ValueType::Callable)
        ->and(ValueType::nameOf($name))->toBe('callable')
        ->and(ValueType::expect('', $name, ValueType::String, ValueType::Callable))->toBe(ValueType::Callable)
        ->and(ValueType::expect('', $name, ValueType::String))->toBe(ValueType::String);
});
