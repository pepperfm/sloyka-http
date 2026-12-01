<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * @param array<string, list<string>|string> $headers
 */
function json(mixed $data, int $status = 200, array $headers = []): JsonResponse
{
    return new JsonResponse($data, $status, $headers);
}
