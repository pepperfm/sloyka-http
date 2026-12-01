<?php

declare(strict_types=1);

namespace Sloyka\Http;

use Sloyka\Core\ModuleContract;
use Sloyka\Core\Registration;

use function DI\autowire;
use function DI\get;
use function DI\value;

/*
 * Регистрирует HTTP entrypoint без выбора маршрутизатора или kernel.
 */
final readonly class HttpModule implements ModuleContract
{
    /**
     * @param list<string> $allowedHosts
     * @param list<\Closure|string> $middleware
     */
    public function __construct(
        private array $allowedHosts = ['localhost', '127.0.0.1', '[::1]'],
        private array $middleware = [],
        private DiagnosticPolicy $diagnostics = new DiagnosticPolicy(),
    ) {
    }

    public function id(): string
    {
        return 'http';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Registration $registration): void
    {
        $registration->define(DiagnosticPolicy::class, value($this->diagnostics), overridable: false);
        $registration->define(HostPolicy::class, value(new HostPolicy($this->allowedHosts)), overridable: false);
        self::validateMiddleware($this->middleware);
        /* Копируем значения, не сохраняя PHP references элементов исходного массива. */
        $middleware = [];
        foreach ($this->middleware as $item) {
            $middleware[] = $item;
        }
        $registration->metadata('middleware', array_map(
            static fn(\Closure|string $item): string => $item instanceof \Closure ? 'closure' : $item,
            $middleware,
        ));
        $registration->define(MiddlewarePipeline::class, autowire(), overridable: false);
        $registration->define(RequestTransport::class, autowire(), overridable: false);
        $registration->define(FlashData::class, autowire(), overridable: false);
        DiagnosticPolicy::class
            |> get(...)
            |> (fn($x) => autowire()
                ->constructorParameter('middleware', value($middleware))
                ->constructorParameter('transport', get(RequestTransport::class))
                ->constructorParameter('diagnostics', $x))
            |> (fn($x) => $registration->define(HttpEntrypoint::class, $x, overridable: false));
    }

    /**
     * @param array<array-key, mixed> $middleware
     */
    private static function validateMiddleware(array $middleware): void
    {
        if (!array_is_list($middleware)) {
            throw new \InvalidArgumentException('Global middleware must be an ordered list.');
        }
        foreach ($middleware as $item) {
            if (!$item instanceof \Closure && (!is_string($item) || trim($item) === '')) {
                throw new \InvalidArgumentException('Invalid global middleware declaration.');
            }
        }
    }
}
