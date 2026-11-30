<?php

declare(strict_types=1);

namespace Componenta\Types;

/** Native runtime predicates, including resource and non-value return types. */
enum BuiltinType: string
{
    case Array = 'array';
    case Bool = 'bool';
    case Callable = 'callable';
    case False = 'false';
    case Float = 'float';
    case Int = 'int';
    case Iterable = 'iterable';
    case Mixed = 'mixed';
    case Never = 'never';
    case Null = 'null';
    case Object = 'object';
    case Resource = 'resource';
    case String = 'string';
    case True = 'true';
    case Void = 'void';
}
