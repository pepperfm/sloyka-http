<?php

declare(strict_types=1);

namespace Sloyka\Http\Diagnostics;

use Sloyka\Http\Errors\ErrorMapper;
use Sloyka\Http\Transport\HostPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Explicit local-only exception policy; never infer debug from request data.
 */
final readonly class DiagnosticPolicy
{
    private DiagnosticRenderer $defaultRenderer;

    /**
     * @param (\Closure(\Throwable): string)|null $renderer trusted renderer seam
     */
    public function __construct(
        string $root = '',
        private bool $enabled = false,
        private ?\Closure $renderer = null,
    ) {
        $this->defaultRenderer = new DiagnosticRenderer($root);
    }

    public function response(\Throwable $error, ?Request $original): Response
    {
        $neutral = ErrorMapper::fromThrowable($error);

        return $neutral->getStatusCode() === 500 ? $this->serverError($error, $original) : $neutral;
    }

    public function serverError(\Throwable $error, ?Request $original): Response
    {
        try {
            if ($original !== null && $this->allows($original)) {
                $body = $this->renderer === null
                    ? $this->defaultRenderer->render($error)
                    : ($this->renderer)($error);
                if ($body !== '' && strlen($body) <= 8192) {
                    return new Response($body, 500, [
                        'Content-Type' => 'text/html; charset=UTF-8',
                        'Cache-Control' => 'no-store, private',
                        'X-Content-Type-Options' => 'nosniff',
                        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'",
                    ]);
                }
            }
        } catch (\Throwable) {
            /* Diagnostic failure must not replace the safe error policy. */
        }

        return ErrorMapper::response(500);
    }

    private function allows(Request $request): bool
    {
        if (
            !$this->enabled
            || !in_array(PHP_SAPI, ['cli', 'cli-server'], true)
            || !in_array($request->server->get('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || $request->isFromTrustedProxy()
        ) {
            return false;
        }
        if (
            array_any($request->headers->keys(), fn($name) => str_starts_with($name, 'x-forwarded-')
            || in_array($name, [
                'forwarded', 'x-forwarded', 'via', 'x-real-ip', 'cf-connecting-ip', 'true-client-ip', 'x-original-url',
                'x-rewrite-url',
            ], true))
        ) {
            return false;
        }
        new HostPolicy(['localhost', '127.0.0.1', '[::1]'])->validate($request);

        return true;
    }
}
