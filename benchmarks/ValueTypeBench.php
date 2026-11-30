<?php

declare(strict_types=1);

namespace Componenta\Types\Benchmarks;

use Componenta\Types\TypeMode;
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

    public function benchNativeMode(): void
    {
        if (ValueType::of($this->value, TypeMode::Native) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectSingle(): void
    {
        if (ValueType::expect('Unexpected %s.', $this->value, ValueType::Int) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectEmptyMessageSuccess(): void
    {
        if (ValueType::expect('', $this->value, ValueType::Int) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectVariadic(): void
    {
        if (ValueType::expect('Unexpected %s.', $this->value, ValueType::Float, ValueType::Int) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectUnpacked(): void
    {
        if (ValueType::expect('Unexpected %s.', $this->value, ...[ValueType::Float, ValueType::Int]) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectMany(): void
    {
        if (ValueType::expect(
            '',
            $this->value,
            ValueType::String,
            ValueType::Float,
            ValueType::Array,
            ValueType::Object,
            ValueType::Null,
            ValueType::Int,
        ) !== ValueType::Int) {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchExpectCallable(): void
    {
        if (ValueType::expect('Unexpected %s.', 'strlen', ValueType::String, ValueType::Callable) !== ValueType::Callable) {
            throw new \LogicException('Unexpected callable type.');
        }
    }

    public function benchExpectDefaultMismatch(): void
    {
        try {
            ValueType::expect('', $this->value, ValueType::String, ValueType::Array);
        } catch (\InvalidArgumentException $error) {
            if ($error->getMessage() === 'Expected one of [string, array], got int.') {
                return;
            }

            throw $error;
        }

        throw new \LogicException('Expected mismatch.');
    }

    public function benchExpectCustomMismatch(): void
    {
        try {
            ValueType::expect('Unexpected %s.', $this->value, ValueType::String, ValueType::Array);
        } catch (\InvalidArgumentException $error) {
            if ($error->getMessage() === 'Unexpected int.') {
                return;
            }

            throw $error;
        }

        throw new \LogicException('Expected mismatch.');
    }

    public function benchName(): void
    {
        if (ValueType::nameOf($this->value) !== 'int') {
            throw new \LogicException('Unexpected type.');
        }
    }

    public function benchCallableString(): void
    {
        if (ValueType::of('strlen') !== ValueType::Callable) {
            throw new \LogicException('Unexpected callable type.');
        }
    }

    public function benchCallableArray(): void
    {
        if (ValueType::of([\DateTime::class, 'createFromFormat']) !== ValueType::Callable) {
            throw new \LogicException('Unexpected callable type.');
        }
    }

    public function benchObjectClass(): void
    {
        if (ValueType::nameOf($this->object) !== \stdClass::class) {
            throw new \LogicException('Unexpected class.');
        }
    }
}
