<?php

declare(strict_types=1);

use Componenta\Types\TypeMode;
use Componenta\Types\ValueType;

require_once dirname(__DIR__) . '/src/TypeMode.php';
require_once dirname(__DIR__) . '/src/ValueType.php';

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
];

$checks = 0;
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
            [ValueType::expect($value, ValueType::from($expected))->value, $expected],
            [ValueType::expect($value, [ValueType::from($native)])->value, $native],
            [ValueType::expect($value, ValueType::from($native), ValueType::from($expected))->value, $expected],
            [ValueType::expect($value, [ValueType::from($expected)], ValueType::from($native), 'Unused %s')->value, $expected],
        ] as [$actual, $wanted]) {
            if ($actual !== $wanted) {
                throw new RuntimeException(sprintf('Expected %s, got %s.', $wanted, $actual));
            }
            ++$checks;
        }
    }
} finally {
    fclose($stream);
}

printf("OK: %d native value-type differential checks\n", $checks);
