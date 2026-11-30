<?php

declare(strict_types=1);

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
            expect(ValueType::of($value))->toBe($expected)
                ->and($expected->value)->toBe($name)
                ->and(ValueType::nameOf($value))->toBe(is_object($value) ? get_class($value) : $name);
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


test('nameOf accepts exactly one parameter and always identifies object classes', function (): void {
    $method = new ReflectionMethod(ValueType::class, 'nameOf');

    expect($method->getNumberOfParameters())->toBe(1)
        ->and($method->getNumberOfRequiredParameters())->toBe(1)
        ->and(ValueType::nameOf(new stdClass()))->toBe(stdClass::class)
        ->and(ValueType::nameOf(static fn() => null))->toBe(Closure::class)
        ->and(ValueType::nameOf(ValueType::Object))->toBe(ValueType::class);
});
