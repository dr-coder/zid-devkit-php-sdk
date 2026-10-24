<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

use ZidDevkit\Sdk\Exception\InvalidArgumentException;

/**
 * Merchant (manager) API client core: one instance per store.
 *
 * Headers on every call: Authorization: Bearer <authorization>, X-Manager-Token: <manager_token>,
 * Accept: application/json, Accept-Language, and Store-Id when store_id is configured. The product
 * family (/v1/products*, /v1/attributes*, /v1/locations*, /v1/downloadables*) also gets Role: Manager
 * and Access-Token (same value as X-Manager-Token). Tokens are never logged or exposed by var_dump().
 */
abstract class MerchantClient extends BaseClient
{
    /** Path prefixes that need Role: Manager + Access-Token (and Store-Id). */
    public const PRODUCT_FAMILY = ['/v1/products', '/v1/attributes', '/v1/locations', '/v1/downloadables'];

    private string $authorization;
    private string $managerToken;
    private ?string $storeId = null;
    private ?string $currency = null;

    /**
     * @param array{authorization: string, manager_token: string, store_id?: int|string|null,
     *   language?: string, currency?: string|null, base_url?: string, timeout?: float,
     *   transport?: \ZidDevkit\Sdk\Http\Transport, rate_limiter?: \ZidDevkit\Sdk\RateLimit\RateLimiter,
     *   retry_on_429?: bool, max_retry_after?: int, sleeper?: callable, user_agent?: string} $config
     *
     * authorization = the token response's "authorization" field (sent as Bearer);
     * manager_token = the token response's "access_token" field (sent as X-Manager-Token).
     */
    public function __construct(array $config)
    {
        $this->configure($config, ['authorization', 'manager_token', 'store_id', 'currency']);
        foreach (['authorization', 'manager_token'] as $key) {
            if (!isset($config[$key]) || !is_string($config[$key]) || trim($config[$key]) === '') {
                throw new InvalidArgumentException("Config '{$key}' is required (non-empty string).");
            }
        }
        $this->authorization = trim((string) preg_replace('/^Bearer\s+/i', '', $config['authorization']));
        $this->managerToken = trim($config['manager_token']);
        $storeId = $config['store_id'] ?? null;
        if ($storeId !== null && $storeId !== '') {
            if (!preg_match('/^\d+$/', (string) $storeId)) {
                throw new InvalidArgumentException('store_id must be the numeric Zid store id.');
            }
            $this->storeId = (string) $storeId;
        }
        $currency = $config['currency'] ?? null;
        $this->currency = $currency === null || $currency === '' ? null : strtoupper((string) $currency);
    }

    /**
     * Build a client straight from the OAuth token response
     * ({"authorization": "...", "access_token": "...", ...}).
     *
     * @param array<string, mixed> $tokenResponse
     * @param array<string, mixed> $config extra config (language, transport, ...)
     */
    public static function fromTokenResponse(array $tokenResponse, int|string|null $storeId = null, array $config = []): static
    {
        return new static([
            'authorization' => (string) ($tokenResponse['authorization'] ?? ''),
            'manager_token' => (string) ($tokenResponse['access_token'] ?? ''),
            'store_id' => $storeId,
        ] + $config);
    }

    public function storeId(): ?string
    {
        return $this->storeId;
    }

    protected function buildHeaders(string $path, array $endpoint, array $options): array
    {
        $family = $endpoint['family'] ?? false;
        if (!empty($endpoint['generic'])) {
            foreach (self::PRODUCT_FAMILY as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    $family = true;
                }
            }
        }
        if (!empty($endpoint['store']) && $this->storeId === null) {
            throw new InvalidArgumentException(sprintf('%s needs the Store-Id header: pass "store_id" in the client config '
                . '(read it once from $zid->account->store()[\'store\'][\'id\'] and save it with the tokens).', $endpoint['name'] ?? $path));
        }
        $currency = $options['currency'] ?? (!empty($endpoint['currency']) ? $this->currency : null);
        if (($endpoint['currency'] ?? 0) === 2 && ($currency === null || $currency === '')) {
            throw new InvalidArgumentException(sprintf('%s requires the Currency header: pass "currency" (ISO 4217, e.g. SAR) '
                . 'in the client config or in $options.', $endpoint['name'] ?? $path));
        }

        $headers = [
            'Authorization' => 'Bearer ' . $this->authorization,
            'X-Manager-Token' => $this->managerToken,
            'Accept' => 'application/json',
            'Accept-Language' => (string) ($options['language'] ?? $this->language),
            'User-Agent' => $this->userAgent,
        ];
        if ($this->storeId !== null) {
            $headers['Store-Id'] = $this->storeId;
        }
        if ($family) {
            $headers['Role'] = 'Manager';
            $headers['Access-Token'] = $this->managerToken;
        }
        if ($currency !== null && $currency !== '') {
            $headers['Currency'] = strtoupper((string) $currency);
        }
        return $headers;
    }

    protected function rateLimitKey(): string
    {
        return $this->storeId !== null ? 'zid:' . $this->storeId : 'zid:token:' . substr(hash('sha256', $this->managerToken), 0, 16);
    }

    /** Never expose credentials through var_dump()/print_r(). */
    public function __debugInfo(): array
    {
        return [
            'base_url' => $this->baseUrl,
            'store_id' => $this->storeId,
            'language' => $this->language,
            'currency' => $this->currency,
            'authorization' => '<redacted>',
            'manager_token' => '<redacted>',
        ];
    }
}
