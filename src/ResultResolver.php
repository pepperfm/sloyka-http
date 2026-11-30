<?php

declare(strict_types=1);

namespace Framework\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Опциональное преобразование результата контроллера в HTTP-ответ. */
interface ResultResolver
{
    public function resolve(Request $request, mixed $result): ?Response;
}
