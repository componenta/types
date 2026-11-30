<?php

declare(strict_types=1);

namespace Componenta\Types\Benchmarks;

use Componenta\Types\ValueType;
use PhpBench\Attributes as Bench;

#[Bench\Revs(10000)]
#[Bench\Iterations(5)]
final class ValueTypeBench
{
    private mixed $value = 42;
    private object $object;

    public function __construct()
    {
        $this->object = new \stdClass();
    }

    public function benchNativeType(): void
    {
        if (gettype($this->value) !== 'integer') {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchDetect(): void
    {
        if (ValueType::of($this->value) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchName(): void
    {
        if (ValueType::nameOf($this->value) !== 'int') {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchObjectClass(): void
    {
        if (ValueType::nameOf($this->object, true) !== \stdClass::class) {
            throw new \LogicException('Unexpected class.');
        }
    }
}
