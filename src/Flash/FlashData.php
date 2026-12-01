<?php

declare(strict_types=1);

namespace Sloyka\Http\Flash;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class FlashData
{
    private const string KEY = '_sloyka.flash';

    /**
     * @var \WeakMap<Request, array{
     *     response: Response,
     *     content: string,
     *     value: array{target: string, data: array<string, mixed>}
     * }>
     */
    private \WeakMap $deliveries;

    /**
     * @var \WeakMap<Request, array{response: RedirectResponse, target: string, data: array<string, mixed>}>
     */
    private \WeakMap $pending;

    public function __construct()
    {
        $this->deliveries = new \WeakMap();
        $this->pending = new \WeakMap();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function queue(Request $request, RedirectResponse $response, array $data): void
    {
        if ($data === []) {
            return;
        }
        if (!$request->hasSession() || !$request->getSession()->isStarted()) {
            throw new \LogicException('Redirect flash requires an active session.');
        }
        $this->pending[$request] = [
            'response' => $response,
            'target' => $response->getTargetUrl(),
            'data' => $data,
        ];
    }

    /**
     * @return array{target: string, data: array<string, mixed>}|null
     */
    public function peek(Request $request, Request $original): ?array
    {
        if (!$original->isMethod('GET') || !$request->hasSession() || !$request->getSession()->isStarted()) {
            return null;
        }
        $purpose = implode(',', [...$original->headers->all('Purpose'), ...$original->headers->all('Sec-Purpose')]);
        if (str_contains(strtolower($purpose), 'prefetch')) {
            return null;
        }
        $value = $request->getSession()->get(self::KEY);

        return is_array($value)
            && ($value['target'] ?? null) === $original->getRequestUri()
            && is_array($value['data'] ?? null)
            ? $value
            : null;
    }

    /**
     * @param array{target: string, data: array<string, mixed>} $value
     */
    public function delivered(Request $request, Response $response, array $value): void
    {
        $content = $response->getContent();
        if ($response->getStatusCode() === 200 && is_string($content) && $content !== '') {
            $this->deliveries[$request] = ['response' => $response, 'content' => $content, 'value' => $value];
        }
    }

    /**
     * @internal
     */
    public function finish(Request $request, Response $response): void
    {
        $delivery = $this->deliveries[$request] ?? null;
        if (
            $delivery !== null
            && $response === $delivery['response']
            && $response->getStatusCode() === 200
            && $response->getContent() === $delivery['content']
            && $request->getSession()->get(self::KEY) === $delivery['value']
        ) {
            $request->getSession()->remove(self::KEY);
        }
        $pending = $this->pending[$request] ?? null;
        if (
            $pending !== null
            && $response === $pending['response']
            && $response->getStatusCode() === 303
            && $response->headers->get('Location') === $pending['target']
        ) {
            $request->getSession()->set(self::KEY, ['target' => $pending['target'], 'data' => $pending['data']]);
        }
    }

    /**
     * @internal
     */
    public function forget(Request $request): void
    {
        unset($this->deliveries[$request], $this->pending[$request]);
    }
}
