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
        [$closed, ValueType::ClosedResource, 'resource (closed)'],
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

test('resource classification follows changes to the live handle', function (): void {
    $resource = fopen('php://temp', 'w+');
    $copy = $resource;
    expect(ValueType::of($resource))->toBe(ValueType::Resource);
    fclose($resource);
    expect(ValueType::of($resource))->toBe(ValueType::ClosedResource)
        ->and(ValueType::of($copy))->toBe(ValueType::ClosedResource);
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
    expect(array_map(static fn(ValueType $type): string => $type->value, ValueType::cases()))
        ->toBe(['null', 'bool', 'int', 'float', 'string', 'array', 'object', 'callable', 'resource', 'resource (closed)', 'unknown type']);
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
            ->and(ValueType::expect([$class, 'run'], ValueType::Array))->toBe(ValueType::Array);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect returns the actual matched category for a single type or list', function (): void {
    $closure = static fn() => null;
    expect(ValueType::expect(42, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect(42, [ValueType::Int, ValueType::Float]))->toBe(ValueType::Int)
        ->and(ValueType::expect(1.0, [ValueType::Int, ValueType::Float]))->toBe(ValueType::Float)
        ->and(ValueType::expect(null, [ValueType::Null]))->toBe(ValueType::Null)
        ->and(ValueType::expect(false, [ValueType::Bool, ValueType::Bool]))->toBe(ValueType::Bool)
        ->and(ValueType::expect('strlen', ValueType::Callable))->toBe(ValueType::Callable)
        ->and(ValueType::expect('strlen', ValueType::String))->toBe(ValueType::String)
        ->and(ValueType::expect($closure, [ValueType::Object, ValueType::Callable]))->toBe(ValueType::Callable)
        ->and(ValueType::expect($closure, [ValueType::Callable, ValueType::Object]))->toBe(ValueType::Callable)
        ->and(ValueType::expect($closure, ValueType::Object))->toBe(ValueType::Object)
        ->and(ValueType::expect($closure, [ValueType::String, ValueType::Object]))->toBe(ValueType::Object);
});

test('expect reports a mismatch without exposing the inspected value', function (): void {
    $secret = 'secret-token-do-not-log';
    $cases = [
        [$secret, ValueType::Int, 'Expected one of [int], got string.'],
        [42, [ValueType::Float, ValueType::String], 'Expected one of [float, string], got int.'],
        ['strlen', ValueType::Array, 'Expected one of [array], got string.'],
        [$secret, ValueType::Callable, 'Expected one of [callable], got string.'],
        [static fn() => null, ValueType::String, 'Expected one of [string], got object.'],
        [42, [ValueType::Callable, ValueType::String], 'Expected one of [callable, string], got int.'],
    ];
    foreach ($cases as [$value, $expected, $message]) {
        try {
            ValueType::expect($value, $expected);
            test()->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $error) {
            expect($error::class)->toBe(InvalidArgumentException::class)
                ->and($error->getMessage())->toBe($message)
                ->and($error->getMessage())->not->toContain($secret);
        }
    }
});

test('expect rejects invalid lists before inspecting even potentially callable values', function (): void {
    $class = 'ComponentaTypesInvalidExpected';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        foreach ([[], [1 => ValueType::Callable], ['type' => ValueType::Callable], [0 => ValueType::Callable, 2 => ValueType::Array]] as $list) {
            expect(fn() => ValueType::expect($class . '::run', $list))
                ->toThrow(InvalidArgumentException::class, 'Expected types must be a non-empty list of ValueType cases.');
        }
        foreach ([['string'], [null], [new stdClass()], [TypeMode::Native], [[ValueType::String]], [ValueType::Callable, 'int']] as $list) {
            expect(fn() => ValueType::expect($class . '::run', $list))
                ->toThrow(InvalidArgumentException::class, 'Each expected type must be a ValueType case.');
        }
        expect($loads)->toBe([]);
        // The entire list is validated even if its first member would match.
        expect(fn() => ValueType::expect(42, [ValueType::Int, 'invalid']))
            ->toThrow(InvalidArgumentException::class, 'Each expected type must be a ValueType case.');
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect detects once and snapshots referenced list entries before autoload', function (): void {
    $name = 'ComponentaTypesExpectMissing';
    $expected = ValueType::String;
    $list = [&$expected, ValueType::Callable];
    $loads = [];
    $loader = static function (string $class) use (&$expected, &$loads): void {
        $loads[] = $class;
        $expected = ValueType::Object;
    };
    spl_autoload_register($loader);
    try {
        expect(ValueType::expect($name . '::run', $list))->toBe(ValueType::String)
            ->and($loads)->toBe([$name])
            ->and($expected)->toBe(ValueType::Object);

        $loads = [];
        expect(fn() => ValueType::expect($name . '::run', ValueType::Callable))
            ->toThrow(InvalidArgumentException::class, 'Expected one of [callable], got string.');
        expect($loads)->toBe([$name]);
    } finally {
        spl_autoload_unregister($loader);
    }
});


test('expect infers callable precedence exclusively from the expected types', function (): void {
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
        expect(ValueType::expect($value, $native))->toBe($native)
            ->and(ValueType::expect($value, [$native, ValueType::Int]))->toBe($native)
            ->and(ValueType::expect($value, ValueType::Callable))->toBe(ValueType::Callable)
            ->and(ValueType::expect($value, [$native, ValueType::Callable]))->toBe(ValueType::Callable)
            ->and(ValueType::expect($value, [ValueType::Callable, $native]))->toBe(ValueType::Callable);
    }

    expect(ValueType::expect('not_a_known_function_123', [ValueType::Callable, ValueType::String]))->toBe(ValueType::String)
        ->and(ValueType::expect([], [ValueType::Callable, ValueType::Array]))->toBe(ValueType::Array)
        ->and(ValueType::expect(new stdClass(), [ValueType::Callable, ValueType::Object]))->toBe(ValueType::Object);
});

test('expect skips callable lookup unless it is among the expected types', function (): void {
    $class = 'ComponentaTypesExpectWithoutCallable';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        expect(ValueType::expect($class . '::run', ValueType::String))->toBe(ValueType::String)
            ->and(ValueType::expect([$class, 'run'], [ValueType::Int, ValueType::Array]))->toBe(ValueType::Array);
        expect(fn() => ValueType::expect($class . '::run', ValueType::Int))
            ->toThrow(InvalidArgumentException::class, 'Expected one of [int], got string.');
        expect($loads)->toBe([]);
        expect(ValueType::expect($class . '::run', [ValueType::Callable, ValueType::String]))->toBe(ValueType::String)
            ->and($loads)->toBe([$class]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('expect supports literal mismatch message templates without evaluating arbitrary formats', function (): void {
    $cases = [
        [42, ValueType::String, 'Expected a string, got %s.', 'Expected a string, got int.'],
        [42, [ValueType::Float, ValueType::String], 'Invalid type: %s (%s).', 'Invalid type: int (int).'],
        [static fn() => null, ValueType::Int, 'Received %s.', 'Received object.'],
        [42, ValueType::Callable, 'Callback required; got %s.', 'Callback required; got int.'],
        ['secret-token', ValueType::Int, 'Invalid argument.', 'Invalid argument.'],
        [false, ValueType::String, '', ''],
        [42, ValueType::String, '100% invalid: %s; %d remains literal.', '100% invalid: int; %d remains literal.'],
    ];
    foreach ($cases as [$value, $expected, $message, $formatted]) {
        try {
            ValueType::expect($value, $expected, message: $message);
            test()->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $error) {
            expect($error->getMessage())->toBe($formatted);
        }
    }

    expect(ValueType::expect(42, ValueType::Int, 'Unused %s'))->toBe(ValueType::Int);
    expect(fn() => ValueType::expect(42, [], 'Unused %s'))
        ->toThrow(InvalidArgumentException::class, 'Expected types must be a non-empty list of ValueType cases.');
});


test('expect accepts any number of additional expected types and an optional final message', function (): void {
    expect(ValueType::expect(42, ValueType::Float, ValueType::Int))->toBe(ValueType::Int)
        ->and(ValueType::expect(42, ValueType::String, ValueType::Float, ValueType::Int, ValueType::Null))->toBe(ValueType::Int)
        ->and(ValueType::expect('strlen', ValueType::String, ValueType::Callable))->toBe(ValueType::Callable)
        ->and(ValueType::expect('strlen', ValueType::Callable, ValueType::String))->toBe(ValueType::Callable)
        ->and(ValueType::expect('strlen', [ValueType::Int, ValueType::String], ValueType::Callable))->toBe(ValueType::Callable)
        ->and(ValueType::expect('strlen', ValueType::Int, ValueType::String, 'Unused %s'))->toBe(ValueType::String)
        ->and(ValueType::expect(static fn() => null, ValueType::Object, ValueType::Callable))->toBe(ValueType::Callable)
        ->and(ValueType::expect(42, [ValueType::String], ValueType::Float, ValueType::Int, message: 'Unused %s'))->toBe(ValueType::Int)
        ->and(ValueType::expect(42, ValueType::Int, ValueType::Int))->toBe(ValueType::Int);

    expect(fn() => ValueType::expect(false, ValueType::String, ValueType::Callable, ValueType::Array))
        ->toThrow(InvalidArgumentException::class, 'Expected one of [string, callable, array], got bool.');
    expect(fn() => ValueType::expect(false, [ValueType::String, ValueType::Array], ValueType::Callable, 'Got %s.'))
        ->toThrow(InvalidArgumentException::class, 'Got bool.');
    expect(fn() => ValueType::expect(42, ValueType::Float, ValueType::String, message: 'Unexpected %s.'))
        ->toThrow(InvalidArgumentException::class, 'Unexpected int.');
});

test('expect rejects malformed variadic arguments before inspecting the value', function (): void {
    $class = 'ComponentaTypesInvalidVariadic';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        $candidate = $class . '::run';
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, 'Message', ValueType::String))
            ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, 'First', 'Second'))
            ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, '', ValueType::String))
            ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, typo: 'Message'))
            ->toThrow(InvalidArgumentException::class, 'Only the mismatch message may be passed as a named variadic argument.');
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, message: ValueType::String))
            ->toThrow(InvalidArgumentException::class, 'Only the mismatch message may be passed as a named variadic argument.');
        expect(fn() => ValueType::expect($candidate, ValueType::Callable, 'First', message: 'Second'))
            ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
        expect(fn() => ValueType::expect($candidate, [], ValueType::Callable))
            ->toThrow(InvalidArgumentException::class, 'Expected types must be a non-empty list of ValueType cases.');
        expect(fn() => ValueType::expect($candidate, [ValueType::String, 'invalid'], ValueType::Callable))
            ->toThrow(InvalidArgumentException::class, 'Each expected type must be a ValueType case.');
        expect(fn() => ValueType::expect(42, ValueType::Int, 'Message', ValueType::Float))
            ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
        expect($loads)->toBe([]);
    } finally {
        spl_autoload_unregister($loader);
    }
});

test('variadic expect selects the mode from every expected type and classifies once', function (): void {
    $class = 'ComponentaTypesVariadicUnknown';
    $loads = [];
    $loader = static function (string $name) use (&$loads): void { $loads[] = $name; };
    spl_autoload_register($loader);
    try {
        expect(ValueType::expect($class . '::run', ValueType::String, ValueType::Int))->toBe(ValueType::String)
            ->and($loads)->toBe([]);
        expect(ValueType::expect($class . '::run', ValueType::String, ValueType::Int, ValueType::Callable, 'Unused %s'))
            ->toBe(ValueType::String)
            ->and($loads)->toBe([$class]);
        $loads = [];
        expect(fn() => ValueType::expect($class . '::run', ValueType::Int, ValueType::Callable, message: 'Received %s.'))
            ->toThrow(InvalidArgumentException::class, 'Received string.');
        expect($loads)->toBe([$class]);
    } finally {
        spl_autoload_unregister($loader);
    }
});


test('expect accepts unpacked type arguments and a named trailing message', function (): void {
    $arguments = [ValueType::Float, ValueType::Int, 'message' => 'Received %s.'];
    expect(ValueType::expect(42, ValueType::String, ...$arguments))->toBe(ValueType::Int)
        ->and(ValueType::expect('strlen', [ValueType::Array], ...[ValueType::String, ValueType::Callable]))
        ->toBe(ValueType::Callable);

    expect(fn() => ValueType::expect(false, ValueType::String, ...$arguments))
        ->toThrow(InvalidArgumentException::class, 'Received bool.');
    expect(fn() => ValueType::expect(42, ValueType::String, ...[ValueType::Float, 'First', 'message' => 'Second']))
        ->toThrow(InvalidArgumentException::class, 'The mismatch message must be the final argument.');
    expect(fn() => ValueType::expect(42, ValueType::String, ...['type' => ValueType::Int]))
        ->toThrow(InvalidArgumentException::class, 'Only the mismatch message may be passed as a named variadic argument.');
});

test('native signature errors are distinct from invalid argument sequences', function (): void {
    expect(fn() => ValueType::expect(42, 'int'))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect(42, ValueType::Int, null))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect(42, ValueType::Int, 1))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect(42, ValueType::Int, TypeMode::Native))->toThrow(TypeError::class);
    expect(fn() => ValueType::expect(42, ValueType::Int, [ValueType::Float]))->toThrow(TypeError::class);
});
