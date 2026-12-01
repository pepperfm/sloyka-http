<?php

declare(strict_types=1);

namespace Sloyka\Http\Errors;

/*
 * Некорректный вход запроса; подробности не выводятся в HTTP response.
 */
final class InputError extends \RuntimeException
{
}
