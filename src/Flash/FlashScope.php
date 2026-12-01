<?php

declare(strict_types=1);

namespace Sloyka\Http\Flash;

use Symfony\Component\HttpFoundation\Request;

final class FlashScope
{
    private static ?self $main = null;

    /**
     * @var \WeakMap<object, self>|null
     */
    private static ?\WeakMap $fibers = null;

    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    private function __construct(private readonly Request $request, private readonly ?self $previous)
    {
    }

    /**
     * @internal
     */
    public static function enter(Request $request): self
    {
        $scope = new self($request, self::current());
        self::set($scope);

        return $scope;
    }

    /**
     * @internal
     */
    public function leave(): void
    {
        self::set($this->previous);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function add(array $data): void
    {
        $scope = self::current() ?? throw new \LogicException('Flash requires an active HTTP request.');
        $scope->data = $data + $scope->data;
    }

    /**
     * @internal
     */
    public static function clear(Request $request): void
    {
        $scope = self::current();
        if ($scope !== null && $scope->request === $request) {
            $scope->data = [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(Request $request): array
    {
        $scope = self::current();

        return $scope !== null && $scope->request === $request ? $scope->data : [];
    }

    /**
     * @internal
     */
    public static function currentRequest(): Request
    {
        $scope = self::current() ?? throw new \LogicException('No active HTTP request.');

        return $scope->request;
    }

    private static function current(): ?self
    {
        $fiber = \Fiber::getCurrent();

        return $fiber === null ? self::$main : (self::$fibers[$fiber] ?? null);
    }

    private static function set(?self $scope): void
    {
        $fiber = \Fiber::getCurrent();
        if ($fiber === null) {
            self::$main = $scope;
        } elseif ($scope !== null) {
            self::$fibers ??= new \WeakMap();
            self::$fibers[$fiber] = $scope;
        } elseif (self::$fibers !== null) {
            unset(self::$fibers[$fiber]);
        }
    }
}
