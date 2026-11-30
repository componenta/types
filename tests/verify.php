<?php

declare(strict_types=1);

// Dependency-free smoke verifier for the same source tree.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Componenta\\Types\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require_once __DIR__ . '/Fixtures.php';

use Componenta\Types\BuiltinType as T;
use Componenta\Types\TypeMatcher as M;
use Componenta\Types\TypeMatchMode as Mode;
use Componenta\Types\Tests\{A, B, Base, Child, OnlyB};

$checks = 0;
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
$values = [null, true, false, 0, 0.0, 1.5, '1', 'strlen', [], [Base::class, 'visible'],
    new Base(), new Child(), new OnlyB(), new ArrayIterator([]), static fn() => null];
foreach ($functions as $function) {
    $type = (new ReflectionFunction($function))->getParameters()[0]->getType();
    foreach ($values as $value) {
        try {
            $function($value);
            $accepted = true;
        } catch (TypeError) {
            $accepted = false;
        }
        if (M::matches($value, $type, Mode::StrictParameter) !== $accepted) {
            throw new RuntimeException(sprintf('Native mismatch: %s vs %s', (string) $type, get_debug_type($value)));
        }
        ++$checks;
    }
}
if (!M::matches('strlen', T::String) || !M::matches([Base::class, 'visible'], T::Callable)) {
    throw new RuntimeException('Overlapping type predicates failed.');
}
printf("OK: %d native differential checks + overlapping predicates\n", $checks);
