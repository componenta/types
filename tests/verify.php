<?php

declare(strict_types=1);

use Componenta\Types\TypeMode;
use Componenta\Types\ValueType;

// The verifier runs in its own process. Deliberately shadow native function
// names in the library namespace to ensure that classification uses PHP builtins.
require_once __DIR__ . '/NativeFunctionShadows.php';
// Exercise a genuinely cold first call without Composer or preloaded enums.
// Loading the package's own declarations is legitimate; Native must not
// resolve the class name embedded in the inspected value.
$loads = [];
$loader = static function (string $class) use (&$loads): void {
    $loads[] = $class;
    match ($class) {
        ValueType::class => require __DIR__ . '/../src/ValueType.php',
        TypeMode::class => require __DIR__ . '/../src/TypeMode.php',
        default => null,
    };
};
spl_autoload_register($loader);
try {
    if (ValueType::expect('', 'ComponentaTypesColdUnknown::run', ValueType::String) !== ValueType::String
        || $loads !== [ValueType::class, TypeMode::class]) {
        throw new RuntimeException('Unexpected cold native classification or autoload.');
    }

    if (ValueType::expect('', 'ComponentaTypesColdUnknown::run', ValueType::String, ValueType::Callable) !== ValueType::String
        || $loads !== [ValueType::class, TypeMode::class, 'ComponentaTypesColdUnknown']) {
        throw new RuntimeException('Unexpected callable classification or autoload.');
    }
} finally {
    spl_autoload_unregister($loader);
}

$stream = fopen('php://memory', 'r+');
$closed = fopen('php://temp', 'r+');
if ($stream === false || $closed === false) {
    throw new RuntimeException('Unable to open the test streams.');
}
fclose($closed);

$recursive = [];
$recursive['self'] = &$recursive;
$values = [
    null, true, false, 0, -1, PHP_INT_MIN, PHP_INT_MAX, 0.0, -0.0, 1.5,
    INF, -INF, NAN, '', '0', '1.0', 'strlen', "\0\xff", 'MissingType::run',
    [], [1, 'a', null], $recursive, [DateTime::class, 'createFromFormat'],
    new stdClass(), new DateTimeImmutable(), new ArrayIterator([]), new class {},
    static fn() => null, ValueType::Int, $stream, $closed,
    new class { public function __invoke(): never { throw new RuntimeException('Candidate invoked.'); } },
    [new DateTimeImmutable(), 'format'], [DateTimeImmutable::class, 'format'],
    [DateTimeImmutable::class, 'missingMethod'], [1 => 'format', 0 => new DateTimeImmutable()],
];

/**
 * Verify the outcome against the independent native category oracle.
 * A null success denotes a mismatch and requires the exact diagnostic.
 */
function checkExpectation(callable $operation, ?string $success, string $failure): void
{
    try {
        $result = $operation();
    } catch (InvalidArgumentException $error) {
        if ($success !== null || $error->getMessage() !== $failure) {
            throw new RuntimeException('Unexpected expectation failure.', previous: $error);
        }

        return;
    }

    if ($success === null || $result->value !== $success) {
        throw new RuntimeException('Unexpected expectation result.');
    }
}

$checks = 0;
$expectations = 0;
$subsetChecks = 0;
$cases = ValueType::cases();
// Verify the finite enum domain behind the two targeted equivalent-mutant exclusions.
foreach ($cases as $first) {
    foreach ($cases as $second) {
        if (($first === $second) !== ($first == $second)) {
            throw new RuntimeException('Unexpected enum equality semantics.');
        }
    }
}
// Cover all non-empty subsets as well as ordered pairs: arbitrary arity,
// all category combinations, and both matching and failing expectations.
$subsets = [];
for ($mask = 1, $limit = 1 << count($cases); $mask < $limit; ++$mask) {
    $types = [];
    $labels = [];
    foreach ($cases as $index => $type) {
        if (($mask & (1 << $index)) !== 0) {
            $types[] = $type;
            $labels[$type->value] = true;
        }
    }

    $subsets[] = [$types, $labels, implode(', ', array_keys($labels))];
}

try {
    foreach ($values as $value) {
        // Use the independent native diagnostic API for scalar and closed-resource
        // labels; normalize object and open-resource diagnostics to their categories.
        $native = match (true) {
            is_object($value) => 'object',
            is_resource($value) => 'resource',
            default => get_debug_type($value),
        };
        $expected = is_callable($value) ? 'callable' : $native;
        $actualClass = is_object($value) ? get_class($value) : $expected;
        $nativeName = is_object($value) ? get_class($value) : $native;
        foreach ([
            [ValueType::of($value)->value, $expected],
            [ValueType::nameOf($value), $actualClass],
            [ValueType::of($value, TypeMode::Native)->value, $native],
            [ValueType::nameOf($value, TypeMode::Native), $nativeName],
            [ValueType::expect('Unexpected %s.', $value, ValueType::from($expected))->value, $expected],
            [ValueType::expect('Unexpected %s.', $value, ValueType::from($native))->value, $native],
            [ValueType::expect('Unexpected %s.', $value, ValueType::from($native), ValueType::from($expected))->value, $expected],
            [ValueType::expect('Unused %s', $value, ...[ValueType::from($expected), ValueType::from($native)])->value, $expected],
        ] as [$actual, $wanted]) {
            if ($actual !== $wanted) {
                throw new RuntimeException(sprintf('Expected %s, got %s.', $wanted, $actual));
            }
            ++$checks;
        }

        // Every ordered pair of enum cases, including duplicates, both public
        // calling forms and exact mismatch diagnostics. Single-case checks also
        // cover all mismatches, not merely the matching case.
        foreach ($cases as $first) {
            $actual = $first === ValueType::Callable ? $expected : $native;
            $success = $first->value === $actual ? $actual : null;
            checkExpectation(
                static fn() => ValueType::expect("Expected {$first->value}, got %s.", $value, $first),
                $success,
                "Expected {$first->value}, got {$actual}.",
            );
            checkExpectation(
                static fn() => ValueType::expect('', $value, $first),
                $success,
                "Expected one of [{$first->value}], got {$actual}.",
            );
            $expectations += 2;

            foreach ($cases as $second) {
                $actual = $first === ValueType::Callable || $second === ValueType::Callable ? $expected : $native;
                $success = $actual === $first->value || $actual === $second->value ? $actual : null;
                $failure = "Expected one of [{$first->value}, {$second->value}], got {$actual}.";

                $message = "Expected one of [{$first->value}, {$second->value}], got %s.";
                checkExpectation(static fn() => ValueType::expect($message, $value, ...[$first, $second]), $success, $failure);
                checkExpectation(static fn() => ValueType::expect($message, $value, $first, $second), $success, $failure);
                checkExpectation(
                    static fn() => ValueType::expect('Actual %s.', $value, $first, $second),
                    $success,
                    "Actual {$actual}.",
                );
                checkExpectation(static fn() => ValueType::expect('', $value, $first, $second), $success, $failure);
                checkExpectation(static fn() => ValueType::expect('', $value, ...[$first, $second]), $success, $failure);
                $expectations += 5;
            }
        }

        foreach ($subsets as [$types, $labels, $description]) {
            $actual = isset($labels['callable']) ? $expected : $native;
            $success = isset($labels[$actual]) ? $actual : null;
            checkExpectation(
                static fn() => ValueType::expect('', $value, ...$types),
                $success,
                "Expected one of [{$description}], got {$actual}.",
            );
            ++$subsetChecks;
        }
    }
} finally {
    fclose($stream);
}

printf("OK: %d native value-type differential checks; %d exhaustive expectation checks; %d subset checks\n", $checks, $expectations, $subsetChecks);
