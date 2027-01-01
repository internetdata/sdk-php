<?php

declare(strict_types=1);

namespace InternetData\Middleware;

/** A selector an adapter can use with the core's warning handler. */
interface WarningSelector
{
    /** @param null|callable(string, string): void $warn A message and its stable warning kind. */
    public function __invoke(mixed $request, ?callable $warn = null): ?string;
}
