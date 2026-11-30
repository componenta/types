<?php

declare(strict_types=1);

namespace Componenta\Types;

enum TypeMode
{
    /** Report the underlying PHP category without checking callability. */
    case Native;

    /** Report Callable before the underlying string, array or object category. */
    case CallableFirst;
}
