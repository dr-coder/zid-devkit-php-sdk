<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

use ZidDevkit\Sdk\Exception\InvalidArgumentException;
use ZidDevkit\Sdk\Http\Response;

/**
 * Storefront (customer) API client core. Session based: the session cookie set by the /auth/*
 * endpoints is captured and replayed on every following call. One instance = one shopper session.
 *
 * Manager tokens are refused here on purpose — never send merchant credentials to storefront calls.
 */
abstract class StorefrontClient extends BaseClient
{
    private ?string $platform = null;
    private ?string $storeId = null;
    private ?string $customerToken = null;
    private ?string $partnerAuthorization = null;
    private CookieJar $cookies;

    /**
     * @param array{base_url?: string, language?: string, platform?: string|null, store_id?: int|string|null,
     *   customer_token?: string|null, authorization?: string|null, cookies?: array<string,string>,
     *   timeout?: float, transport?: \ZidDevkit\Sdk\Http\Transport, rate_limiter?: \ZidDevkit\Sdk\RateLimit\RateLimiter,
     *   retry_on_429?: bool, max_retry_after?: int, sleeper?: callable, user_agent?: string} $config
     *
     * platform: sent as Zid-Client-Platform (use "mobile-app" from mobile apps).
     * store_id / customer_token: sent as Store-Id / X-Customer-Token (documented on the v2 storefront blog API).
     * authorization: Zid-issued partner Bearer token, sent ONLY to the review endpoints that document it.
     * cookies: a previously saved session (see cookies()).
     */
    public function __construct(array $config = [])
    {
        foreach (['manager_token', 'access_token', 'x_manager_token'] as $forbidden) {
            if (array_key_exists($forbidden, $config)) {
                throw new InvalidArgumentException('Manager tokens must never be used with the storefront client.');
            }
        }
        $this->configure($config, ['platform', 'store_id', 'customer_token', 'authorization', 'cookies']);
        $this->platform = isset($config['platform']) && $config['platform'] !== '' ? (string) $config['platform'] : null;
        $this->storeId = isset($config['store_id']) && $config['store_id'] !== '' ? (string) $config['store_id'] : null;
        $this->customerToken = isset($config['customer_token']) && $config['customer_token'] !== '' ? (string) $config['customer_token'] : null;
        $auth = $config['authorization'] ?? null;
        $this->partnerAuthorization = $auth === null || $auth === '' ? null : (string) preg_replace('/^Bearer\s+/i', '', (string) $auth);
        $this->cookies = new CookieJar((array) ($config['cookies'] ?? []));
    }

    /** Current session cookies (name => value) — persist them to resume the session later. */
    public function cookies(): array
    {
        return $this->cookies->all();
    }

    /** @param array<string, string> $cookies */
    public function setCookies(array $cookies): void
    {
        $this->cookies->replace($cookies);
    }

    public function clearSession(): void
    {
        $this->cookies->replace([]);
    }

    protected function buildHeaders(string $path, array $endpoint, array $options): array
    {
        $headers = [
            'Accept' => 'application/json',
            'Accept-Language' => (string) ($options['language'] ?? $this->language),
            'User-Agent' => $this->userAgent,
        ];
        if ($this->platform !== null) {
            $headers['Zid-Client-Platform'] = $this->platform;
        }
        if ($this->storeId !== null) {
            $headers['Store-Id'] = $this->storeId;
        }
        if ($this->customerToken !== null) {
            $headers['X-Customer-Token'] = $this->customerToken;
        }
        if (!empty($endpoint['partner_auth']) && $this->partnerAuthorization !== null) {
            $headers['Authorization'] = 'Bearer ' . $this->partnerAuthorization;
        }
        $cookie = $this->cookies->header();
        if ($cookie !== null) {
            $headers['Cookie'] = $cookie;
        }
        if (isset($options['currency'])) {
            $headers['Currency'] = strtoupper((string) $options['currency']);
        }
        return $headers;
    }

    protected function afterResponse(Response $response): void
    {
        $this->cookies->absorb($response->headerValues('set-cookie'));
    }

    protected function rateLimitKey(): string
    {
        return 'zid-storefront:' . ($this->storeId ?? 'default');
    }

    public function __debugInfo(): array
    {
        return [
            'base_url' => $this->baseUrl,
            'store_id' => $this->storeId,
            'language' => $this->language,
            'platform' => $this->platform,
            'cookies' => array_map(static fn (): string => '<redacted>', $this->cookies->all()),
            'customer_token' => $this->customerToken === null ? null : '<redacted>',
            'authorization' => $this->partnerAuthorization === null ? null : '<redacted>',
        ];
    }
}
