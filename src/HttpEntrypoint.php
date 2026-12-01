<?php

declare(strict_types=1);

namespace Sloyka\Http;

use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\Errors\InputError;
use Sloyka\Http\Flash\FlashScope;
use Sloyka\Http\Middleware\MiddlewarePipeline;
use Sloyka\Http\Transport\HostPolicy;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Core\Application;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/*
 * Владеет HTTP boundary; send выполняется только в SAPI entrypoint.
 */
final readonly class HttpEntrypoint
{
    /**
     * @param list<\Closure|string> $middleware
     */
    public function __construct(
        private HttpKernelInterface $kernel,
        private HostPolicy $hosts,
        private MiddlewarePipeline $pipeline,
        private array $middleware = [],
        private RequestTransport $transport = new RequestTransport(),
        private DiagnosticPolicy $diagnostics = new DiagnosticPolicy(),
    ) {
    }

    /**
     * Внешняя граница охватывает middleware, kernel и единственный prepare().
     * Может завершить request-scoped ресурсы и добавить заголовки к готовому ответу.
     * Должна вызвать next один раз и вернуть тот же подготовленный Response без изменения статуса или тела.
     *
     * @param (\Closure(Request, \Closure(Request): Response): Response)|null $aroundPreparedResponse
     */
    public function handle(Request $request, ?\Closure $aroundPreparedResponse = null): Response
    {
        $method = 'GET';
        $entered = false;
        $flashScope = null;
        $proxyScope = null;
        $original = null;
        try {
            $method = $request->getRealMethod();
            $original = clone $request;
            $proxyScope = $this->hosts->enterProxyScope();
            $this->hosts->validate($request);
            /* M1 не поддерживает HTTP method override и не меняет глобальные настройки Symfony. */
            if ($request->headers->has('X-HTTP-METHOD-OVERRIDE') || $request->getMethod() !== $method) {
                throw new InputError('HTTP method override is not supported.');
            }

            /* Подготовка ответа использует исходный HTTP method/protocol/transport, не изменяемый pipeline Request. */
            $this->transport->enter($request);
            $entered = true;
            $flashScope = FlashScope::enter($request);
            $preparationRequest = $this->transport->original($request);
            $prepare = function (Request $current) use ($preparationRequest): Response {
                $response = $this->pipeline->run(
                    $current,
                    $this->middleware,
                    fn(Request $request): Response => $this->kernel->handle($request)
                );
                if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
                    throw new \LogicException('Deferred responses are not supported.');
                }

                $preparationRequest->setRequestFormat($current->getRequestFormat(null));

                return $response->prepare($preparationRequest);
            };
            if ($aroundPreparedResponse === null) {
                return $prepare($request);
            }

            $prepared = null;
            $response = $this->pipeline->run(
                $request,
                [$aroundPreparedResponse],
                static function (Request $current) use ($prepare, &$prepared): Response {
                    $response = $prepare($current);
                    $prepared = [$response, $response->getStatusCode(), $response->getContent()];

                    return $response;
                });
            if ([$response, $response->getStatusCode(), $response->getContent()] !== $prepared) {
                throw new \LogicException('Prepared response boundary must preserve the prepared response, status and body.');
            }

            return $response;
        } catch (\Throwable $e) {
            $response = $this->diagnostics->response($e, $original);
            /* Error preparation не должна повторно разбирать некорректный method override. */
            return $response->prepare(new Request(server: ['REQUEST_METHOD' => $method]));
        } finally {
            try {
                $flashScope?->leave();
                if ($entered) {
                    $this->transport->leave($request);
                }
            } finally {
                $this->hosts->leaveProxyScope($proxyScope);
            }
        }
    }

    /**
     * @param callable(): Application $bootstrap
     * @param (\Closure(): DiagnosticPolicy)|null $diagnostics trusted config factory, evaluated inside the SAPI guard
     * @param (\Closure(Request, \Closure(Request): Response): Response)|null $aroundPreparedResponse
     */
    public static function serve(
        callable $bootstrap,
        ?\Closure $aroundPreparedResponse = null,
        ?\Closure $diagnostics = null,
    ): void {
        if (self::headersAlreadySent()) {
            throw new \LogicException('HTTP entrypoint requires unsent headers.');
        }

        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $level = ob_get_level();
        $headers = headers_list();
        $status = http_response_code();
        $unexpectedOutput = false;
        /* Не пропускаем данные наружу даже при ob_flush()/ob_end_flush(). */
        ob_start(static function (string $chunk) use (&$unexpectedOutput): string {
            $unexpectedOutput = $unexpectedOutput || $chunk !== '';

            return '';
        });

        $assertClean = static function () use (&$unexpectedOutput, $level, $headers, $status): void {
            if (
                $unexpectedOutput
                || ob_get_level() !== $level + 1
                || ob_get_length() !== 0
                || headers_list() !== $headers
                || http_response_code() !== $status
                || self::headersAlreadySent()
            ) {
                throw new \LogicException('Unexpected SAPI output or headers before response.');
            }
        };

        $original = null;
        $policy = new DiagnosticPolicy();
        try {
            $request = Request::createFromGlobals();
            $original = clone $request;
            $method = $request->getRealMethod();
            if ($diagnostics !== null) {
                /**
                 * @var mixed $candidate PHP does not enforce the callback PHPDoc return type
                 */
                $candidate = $diagnostics();
                if (!$candidate instanceof DiagnosticPolicy) {
                    throw new \LogicException('Invalid diagnostic policy.');
                }
                $policy = $candidate;
            }
            /* До завершения внешней границы проверяем и SAPI, не только prepare(). */
            $boundary = $aroundPreparedResponse === null ? null : static function (Request $current, \Closure $next) use ($aroundPreparedResponse, $assertClean): Response {
                return $aroundPreparedResponse($current, static function (Request $candidate) use ($next, $assertClean): Response {
                    $response = $next($candidate);
                    $assertClean();

                    return $response;
                });
            };
            $response = $bootstrap()->get(self::class)->handle($request, $boundary);
            $assertClean();
        } catch (\Throwable $e) {
            $response = $policy->serverError($e, $original)->prepare(new Request(server: ['REQUEST_METHOD' => $method]));
            if (!self::headersAlreadySent()) {
                header_remove();
            }
        } finally {
            while (ob_get_level() > $level) {
                if (!ob_end_clean()) {
                    break;
                }
            }
        }

        /* Прямые send/header/flush, снятие защитного буфера и non-removable buffers */
        /* не поддерживаются: произвольный доверенный PHP не является sandbox. */
        if (self::headersAlreadySent() || ob_get_level() !== $level) {
            throw new \LogicException('Cannot safely send the HTTP response.');
        }

        $response->send(flush: false);
    }

    /**
     * Состояние SAPI может измениться во время bootstrap/handler.
     *
     * @phpstan-impure
     */
    private static function headersAlreadySent(): bool
    {
        return headers_sent();
    }
}
