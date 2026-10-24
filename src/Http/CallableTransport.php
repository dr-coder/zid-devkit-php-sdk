<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Http;

use ZidDevkit\Sdk\Exception\TransportException;

/**
 * Adapts a closure to the Transport interface.
 *
 * The closure receives a Request and returns either a Response or an array
 * [int $status, array $headers, string $body].
 */
final class CallableTransport implements Transport
{
    /** @var callable(Request): (Response|array{0:int,1:array<string, string|list<string>>,2:string}) */
    private $handler;

    /**
     * @param callable(Request): (Response|array{0:int,1:array<string, string|list<string>>,2:string}) $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function send(Request $request): Response
    {
        $result = ($this->handler)($request);
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result) && isset($result[0])) {
            return new Response((int) $result[0], (array) ($result[1] ?? []), (string) ($result[2] ?? ''));
        }
        throw new TransportException('CallableTransport handler must return a Response or [status, headers, body].');
    }
}
