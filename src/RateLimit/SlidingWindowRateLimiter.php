<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\RateLimit;

/**
 * In-process sliding-window limiter: at most $perMinute requests per key in any 60-second window.
 * Default 55 leaves headroom under Zid's 60/min. Only effective within a single PHP process.
 */
final class SlidingWindowRateLimiter implements RateLimiter
{
    /** @var array<string, list<float>> */
    private array $hits = [];

    /** @var callable(): float */
    private $clock;

    /** @var callable(float): void */
    private $sleeper;

    public function __construct(
        private readonly int $perMinute = 55,
        private readonly float $window = 60.0,
        ?callable $clock = null,
        ?callable $sleeper = null,
    ) {
        if ($perMinute < 1) {
            throw new \ZidDevkit\Sdk\Exception\InvalidArgumentException('perMinute must be >= 1');
        }
        $this->clock = $clock ?? static fn (): float => microtime(true);
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
    }

    public function acquire(string $key): void
    {
        while (true) {
            $now = ($this->clock)();
            $recent = array_values(array_filter(
                $this->hits[$key] ?? [],
                fn (float $t): bool => $now - $t < $this->window
            ));
            if (count($recent) < $this->perMinute) {
                $recent[] = $now;
                $this->hits[$key] = $recent;
                return;
            }
            $this->hits[$key] = $recent;
            $wait = $this->window - ($now - $recent[0]) + 0.01;
            ($this->sleeper)(max(0.01, $wait));
        }
    }

    /** Number of requests recorded for $key in the current window. */
    public function used(string $key): int
    {
        $now = ($this->clock)();
        return count(array_filter($this->hits[$key] ?? [], fn (float $t): bool => $now - $t < $this->window));
    }
}
