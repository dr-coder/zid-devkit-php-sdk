<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Http;

/**
 * An outgoing HTTP request handed to a Transport. Headers may contain secrets: never log them.
 */
final class Request
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly ?string $body = null,
        public readonly float $timeout = 30.0,
    ) {
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return $value;
            }
        }
        return null;
    }

    /** Debug output never includes credential headers. */
    public function __debugInfo(): array
    {
        $safe = [];
        foreach ($this->headers as $key => $value) {
            $safe[$key] = preg_match('/^(authorization|x-manager-token|access-token|x-customer-token|cookie)$/i', (string) $key)
                ? '<redacted>' : $value;
        }
        return ['method' => $this->method, 'url' => $this->url, 'headers' => $safe,
            'body_bytes' => $this->body === null ? 0 : strlen($this->body), 'timeout' => $this->timeout];
    }
}
