<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

/**
 * Base class of the generated resource classes ($zid->orders, $zid->products, ...).
 */
abstract class Resource
{
    public function __construct(protected readonly BaseClient $client)
    {
    }

    /**
     * @param array<string, mixed> $endpoint
     * @param array<string, int|string> $pathArgs
     * @param array<string, mixed> $options
     */
    protected function call(array $endpoint, array $pathArgs, mixed $params, array $options): mixed
    {
        return $this->client->callEndpoint($endpoint, $pathArgs, $params, $options);
    }

    /**
     * @param array<string, mixed> $spec
     * @return \Generator<int, mixed>
     */
    protected function iterate(callable $fetchPage, array $params, array $spec): \Generator
    {
        return $this->client->paginateWith($fetchPage, $params, $spec);
    }
}
