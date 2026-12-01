<?php

declare(strict_types=1);

namespace Sloyka\Http\Middleware;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Around middleware: next действителен только в пределах handle.
 */
interface MiddlewareContract
{
    /**
     * @param \Closure(Request): Response $next
     */
    public function handle(Request $request, \Closure $next): Response;
}
