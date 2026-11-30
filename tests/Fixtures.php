<?php

declare(strict_types=1);

namespace Componenta\Types\Tests;

interface A {}
interface B {}
interface C extends A {}
trait Marker {}
class Base implements A
{
    private static function hidden(): void {}
    protected static function protectedMethod(): void {}
    public static function visible(): void {}
    public function instancePublic(): void {}
    private function instancePrivate(): void {}
    public function acceptInstanceCallable(callable $value): void {}
    public function nativeInstanceCallable(mixed $value): bool
    {
        try {
            $this->acceptInstanceCallable($value);
            return true;
        } catch (\TypeError) {
            return false;
        }
    }
    public static function acceptCallable(callable $value): void {}
    public static function nativeCallable(mixed $value): bool
    {
        try {
            static::acceptCallable($value);
            return true;
        } catch (\TypeError) {
            return false;
        }
    }
    public function types(self $self, ?A $nullable, float $float, iterable $iterable, callable $callable, (A&B)|int|null $dnf): static
    {
        return $this;
    }
}
final class Child extends Base implements B
{
    use Marker;
    public static function childOnly(): void {}
    public function childInstance(): void {}
    private static function childPrivate(): void {}
    public function parentType(parent $value): parent { return $value; }
}
final class OnlyB implements B {}
final class Invokable
{
    public function __invoke(): void {}
}
enum Kind { case One; }
