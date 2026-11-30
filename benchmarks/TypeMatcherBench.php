<?php

declare(strict_types=1);

namespace Componenta\Types\Benchmarks;

use ArrayIterator;
use Componenta\Types\BuiltinType;
use Componenta\Types\TypeContext;
use Componenta\Types\TypeMatcher;
use Countable;
use PhpBench\Attributes as Bench;
use ReflectionClass;
use ReflectionFunction;
use ReflectionType;
use Traversable;

#[Bench\Revs(10000)]
#[Bench\Iterations(5)]
final class TypeMatcherBench
{
    private mixed $number = 42;
    private object $object;
    private ReflectionType $union;
    private ReflectionType $intersection;
    private TypeContext $scope;
    private string $callable = 'strlen';

    public function __construct()
    {
        $this->object = new ArrayIterator([]);
        $this->union = (new ReflectionFunction(static function (int|string $value): void {}))->getParameters()[0]->getType();
        $this->intersection = (new ReflectionFunction(static function (Countable&Traversable $value): void {}))->getParameters()[0]->getType();
        $this->scope = new TypeContext(new ReflectionClass(self::class), receiver: $this);
    }

    private static function visible(): void {}

    public function benchNative(): void { $this->requireMatch(is_int($this->number)); }
    public function benchEnum(): void { $this->requireMatch(TypeMatcher::matches($this->number, BuiltinType::Int)); }
    public function benchNamed(): void { $this->requireMatch(TypeMatcher::matches($this->number, 'int')); }
    public function benchClass(): void { $this->requireMatch(TypeMatcher::matches($this->object, Countable::class)); }
    public function benchUnion(): void { $this->requireMatch(TypeMatcher::matches($this->number, $this->union)); }
    public function benchIntersection(): void { $this->requireMatch(TypeMatcher::matches($this->object, $this->intersection)); }
    public function benchNativeCallable(): void { $this->requireMatch(is_callable($this->callable)); }
    public function benchCallable(): void { $this->requireMatch(TypeMatcher::matches($this->callable, BuiltinType::Callable)); }
    public function benchScopedCallable(): void { $this->requireMatch(TypeMatcher::matches([self::class, 'visible'], BuiltinType::Callable, context: $this->scope)); }

    private function requireMatch(bool $matched): void
    {
        if (!$matched) {
            throw new \LogicException('The benchmark must exercise a successful predicate.');
        }
    }
}
