<?php

declare(strict_types=1);

namespace Sloyka\Http\Middleware;

use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Ленивое разрешение middleware, один синхронный next на каждом уровне.
 */
final readonly class MiddlewarePipeline
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * @param list<\Closure|string> $middleware
     * @param \Closure(Request): Response $terminal
     */
    public function run(Request $request, array $middleware, \Closure $terminal): Response
    {
        return $this->invoke($request, $middleware, $terminal, 0);
    }

    /**
     * @param list<\Closure|string> $middleware
     * @param \Closure(Request): Response $terminal
     */
    private function invoke(Request $request, array $middleware, \Closure $terminal, int $index): Response
    {
        if (!isset($middleware[$index])) {
            return $terminal($request);
        }

        $entry = $middleware[$index];
        $handler = $entry instanceof \Closure ? $entry : $this->container->get($entry);
        if (!$handler instanceof \Closure && !$handler instanceof MiddlewareContract) {
            throw new \LogicException('Invalid middleware.');
        }

        $expectedRequest = $request;
        $continuation = fn(Request $current): Response => $this->invoke($current, $middleware, $terminal, $index + 1);
        $next = static function (Request $candidate) use (&$expectedRequest, &$continuation): Response {
            $invoke = $continuation;
            $expected = $expectedRequest;
            /* После любого вызова next больше не удерживает graph/request. */
            $continuation = null;
            $expectedRequest = null;
            if ($invoke === null || $candidate !== $expected) {
                throw new \LogicException('Middleware next requires the original request and one synchronous invocation.');
            }

            return $invoke($candidate);
        };

        try {
            $response = $handler instanceof MiddlewareContract
                ? $handler->handle($request, $next)
                : $handler($request, $next);
            if (!$response instanceof Response) {
                throw new \LogicException('Invalid middleware response.');
            }

            return $response;
        } finally {
            $continuation = null;
            $expectedRequest = null;
        }
    }
}
