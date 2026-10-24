<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Exception;

/**
 * HTTP 429 (Zid allows 60 requests/minute per app per store). Thrown after the single automatic
 * retry also failed, or immediately when Retry-After exceeds the configured maximum.
 */
class RateLimitException extends ZidException
{
    private ?int $retryAfter = null;

    public function withRetryAfter(?int $seconds): static
    {
        $this->retryAfter = $seconds;
        return $this;
    }

    /** Seconds from the Retry-After header, when present. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
