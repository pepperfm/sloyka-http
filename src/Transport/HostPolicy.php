<?php

declare(strict_types=1);

namespace Sloyka\Http\Transport;

use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;

/*
 * Точный allowlist хостов и явно доверенные прокси.
 */
final readonly class HostPolicy
{
    private const int TRUSTED_HEADERS = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PORT;

    /**
     * @var list<string>
     */
    private array $allowedHosts;

    /**
     * @var list<string>
     */
    private array $trustedProxies;

    /**
     * @param list<string> $allowedHosts
     * @param array<array-key, mixed> $trustedProxies
     */
    public function __construct(array $allowedHosts, array $trustedProxies = [])
    {
        if ($allowedHosts === []) {
            throw new \InvalidArgumentException('Allowed hosts must not be empty.');
        }
        $normalized = [];
        foreach ($allowedHosts as $host) {
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[a-f0-9:]+])$/iD', $host) !== 1) {
                throw new \InvalidArgumentException('Invalid allowed host.');
            }
            $normalized[] = strtolower($host);
        }
        $this->allowedHosts = $normalized;
        if (!array_is_list($trustedProxies)) {
            throw new \InvalidArgumentException('Trusted proxies must be a list.');
        }
        $proxies = [];
        foreach ($trustedProxies as $proxy) {
            if (!is_string($proxy)) {
                throw new \InvalidArgumentException('Invalid trusted proxy address or CIDR.');
            }
            self::validateProxy($proxy);
            $proxies[] = $proxy;
        }
        $this->trustedProxies = $proxies;
    }

    public function validate(Request $request): void
    {
        if ($request->isFromTrustedProxy()) {
            if (
                $this->trustedProxies === []
                || Request::getTrustedProxies() !== $this->trustedProxies
                || Request::getTrustedHeaderSet() !== self::TRUSTED_HEADERS
            ) {
                throw new SuspiciousOperationException('Unexpected trusted proxy configuration.');
            }
            $this->validateForwarding($request);
        }
        $raw = $request->headers->get('host');
        if (
            count($request->headers->all('host')) > 1
            || $raw === null
            || preg_match('/^(?:[a-z0-9.-]+|\[[a-f0-9:]+])(?::([0-9]{1,5}))?$/iD', $raw, $matches) !== 1
        ) {
            throw new SuspiciousOperationException('Invalid host.');
        }
        if (!in_array($request->getHost(), $this->allowedHosts, true)) {
            throw new SuspiciousOperationException('Untrusted host.');
        }
        $port = isset($matches[1]) ? (int) $matches[1] : $request->getPort();
        if (
            $port === null
            || $port < 1
            || $port > 65535
        ) {
            throw new SuspiciousOperationException('Invalid port.');
        }
    }

    /**
     * @internal только для HTTP entrypoint: Symfony хранит trust configuration статически
     *
     * @return array{proxies: array<string>, headers: int<-1, 63>}|null
     */
    public function enterProxyScope(): ?array
    {
        if ($this->trustedProxies === []) {
            return null;
        }
        $headers = Request::getTrustedHeaderSet();
        if ($headers < -1 || $headers > 63) {
            throw new \LogicException('Invalid existing proxy header mask.');
        }
        $previous = ['proxies' => Request::getTrustedProxies(), 'headers' => $headers];
        Request::setTrustedProxies($this->trustedProxies, self::TRUSTED_HEADERS);

        return $previous;
    }

    /**
     * @internal
     *
     * @param array{proxies: array<string>, headers: int<-1, 63>}|null $previous
     */
    public function leaveProxyScope(?array $previous): void
    {
        if ($previous !== null) {
            /* Symfony initializes its mask to -1 before any explicit configuration. */
            Request::setTrustedProxies($previous['proxies'], $previous['headers']); // @phpstan-ignore argument.type
        }
    }

    private static function validateProxy(string $proxy): void
    {
        $parts = explode('/', $proxy);
        $address = $parts[0];
        $ipv4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $ipv6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (
            (!$ipv4 && !$ipv6)
            || count($parts) > 2
            || (isset($parts[1]) && (
                $parts[1] === ''
                || strlen($parts[1]) > 3
                || !ctype_digit($parts[1])
                || (int) $parts[1] < 1
                || (int) $parts[1] > ($ipv4 ? 32 : 128)
            ))
        ) {
            throw new \InvalidArgumentException('Invalid trusted proxy address or CIDR.');
        }
    }

    private function validateForwarding(Request $request): void
    {
        $proto = $request->headers->all('X-Forwarded-Proto');
        $port = $request->headers->all('X-Forwarded-Port');
        if (
            ($proto !== [] && (count($proto) !== 1 || !in_array($proto[0], ['http', 'https'], true)))
            || ($port !== []
                && (
                    count($port) !== 1
                    || !is_string($port[0] ?? null)
                    || strlen($port[0]) > 5
                    || !ctype_digit($port[0])
                    || (int) $port[0] < 1
                    || (int) $port[0] > 65535
                )
            )
        ) {
            throw new SuspiciousOperationException('Invalid trusted forwarding headers.');
        }
    }
}
