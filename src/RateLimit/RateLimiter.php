<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\RateLimit;

/**
 * Optional client-side limiter called before every HTTP attempt. Block (sleep) until a request
 * for $key may be sent. $key identifies the store (Zid limits are per app per store).
 *
 * For multi-process apps (queues, Laravel Horizon) implement this on top of a shared store,
 * e.g. Laravel's RateLimiter / Redis, instead of the in-process SlidingWindowRateLimiter.
 */
interface RateLimiter
{
    public function acquire(string $key): void;
}
