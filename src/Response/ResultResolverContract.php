<?php

declare(strict_types=1);

namespace Sloyka\Http\Response;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Опциональное преобразование результата контроллера в HTTP-ответ.
 */
interface ResultResolverContract
{
    public function resolve(Request $request, mixed $result): ?Response;
}
