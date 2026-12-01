<?php

declare(strict_types=1);

namespace Sloyka\Http;

use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;

/*
 * Точный allowlist хостов; trusted proxies не входят в M1.
 */
final readonly class HostPolicy
{
    /**
     * @var list<string>
     */
    private array $allowedHosts;

    /**
     * @param list<string> $allowedHosts
     */
    public function __construct(array $allowedHosts)
    {
        if ($allowedHosts === []) {
            throw new \InvalidArgumentException('Allowed hosts must not be empty.');
        }
        $normalized = [];
        foreach ($allowedHosts as $host) {
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[a-f0-9:]+\])$/iD', $host) !== 1) {
                throw new \InvalidArgumentException('Invalid allowed host.');
            }
            $normalized[] = strtolower($host);
        }
        $this->allowedHosts = $normalized;
    }

    public function validate(Request $request): void
    {
        if ($request->isFromTrustedProxy()) {
            throw new SuspiciousOperationException('Trusted proxies are not supported.');
        }
        $raw = $request->headers->get('host');
        if (
            count($request->headers->all('host')) > 1
            || $raw === null
            || preg_match('/^(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::([0-9]{1,5}))?$/iD', $raw, $matches) !== 1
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
}
