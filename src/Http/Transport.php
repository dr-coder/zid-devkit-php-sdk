<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Http;

/**
 * Sends one HTTP request. Implement this (or wrap a closure in CallableTransport) to plug in
 * Laravel's Http client, Guzzle, a test double, etc. Must not throw for HTTP error statuses —
 * return the Response; throw TransportException only for network failures.
 */
interface Transport
{
    public function send(Request $request): Response;
}
