<?php

declare(strict_types=1);

namespace Componenta\Types;

enum TypeMatchMode
{
    /** No widening or conversion. */
    case Exact;

    /** Also accepts integers for float, as strict PHP argument passing does. */
    case StrictParameter;
}
