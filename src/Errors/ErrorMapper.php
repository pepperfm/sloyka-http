<?php

declare(strict_types=1);

namespace Sloyka\Http\Errors;

use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/*
 * Единая безопасная политика HTTP errors без доверия к заголовкам исключений.
 */
final class ErrorMapper
{
    public static function fromThrowable(\Throwable $error): Response
    {
        if ($error instanceof UnsupportedMediaTypeHttpException) {
            return self::response(415);
        }
        $input = $error instanceof InputError
            || $error instanceof RequestExceptionInterface
            || ($error instanceof BadRequestHttpException && $error->getPrevious() instanceof RequestExceptionInterface);

        return self::response($input ? 400 : 500);
    }

    /**
     * @param array<string> $allowedMethods
     */
    public static function response(int $status, array $allowedMethods = []): Response
    {
        $headers = [];
        if ($status === 405) {
            if (in_array('GET', $allowedMethods, true) && !in_array('HEAD', $allowedMethods, true)) {
                $allowedMethods[] = 'HEAD';
            }
            $headers['Allow'] = implode(', ', $allowedMethods);
        }

        return new Response(Response::$statusTexts[$status] ?? 'Error', $status, $headers);
    }
}
