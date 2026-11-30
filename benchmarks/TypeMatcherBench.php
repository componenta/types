<?php

declare(strict_types=1);

namespace Componenta\Types\Benchmarks;

use Componenta\Types\BuiltinType;
use Componenta\Types\TypeMatcher;
use PhpBench\Attributes as Bench;

#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
final class TypeMatcherBench
{
    public function benchNative(): void { is_int(42); }
    public function benchEnum(): void { TypeMatcher::matches(42, BuiltinType::Int); }
    public function benchNamed(): void { TypeMatcher::matches(42, 'int'); }
    public function benchCallable(): void { TypeMatcher::matches('strlen', BuiltinType::Callable); }
}
