<?php

declare(strict_types=1);

namespace Sloyka\Http\Transport;

use Symfony\Component\HttpFoundation\Request;

/*
 * Исходный транспорт запроса, изолированный от изменений middleware.
 */
final class RequestTransport
{
    /**
     * @var \WeakMap<Request, Request>
     */
    private \WeakMap $originals;

    public function __construct()
    {
        $this->originals = new \WeakMap();
    }

    /**
     * @internal вызывается только HTTP entrypoint после проверки запроса
     */
    public function enter(Request $request): void
    {
        if (isset($this->originals[$request])) {
            throw new \LogicException('HTTP transport already active.');
        }
        $this->originals[$request] = clone $request;
    }

    /*
     * Копия исходного транспорта; не использовать для session или controller state.
     */
    public function original(Request $request): Request
    {
        return clone ($this->originals[$request] ?? throw new \LogicException('No active HTTP transport.'));
    }

    /**
     * @internal
     */
    public function leave(Request $request): void
    {
        unset($this->originals[$request]);
    }
}
