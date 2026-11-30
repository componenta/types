<?php

declare(strict_types=1);

namespace Componenta\Types;

// Standalone verifier only. None of these userland shadows may be invoked.
function is_callable(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function gettype(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function is_object(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function is_string(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function in_array(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function sprintf(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function implode(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function array_map(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function str_replace(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}

function array_is_list(mixed ...$arguments): never
{
    throw new \LogicException('Unexpected namespaced function: ' . __FUNCTION__);
}
