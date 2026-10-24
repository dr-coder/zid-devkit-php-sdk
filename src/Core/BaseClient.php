<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

use ZidDevkit\Sdk\Exception\InvalidArgumentException;
use ZidDevkit\Sdk\Exception\RateLimitException;
use ZidDevkit\Sdk\Http\CurlTransport;
use ZidDevkit\Sdk\Http\Request;
use ZidDevkit\Sdk\Http\Response;
use ZidDevkit\Sdk\Http\Transport;
use ZidDevkit\Sdk\RateLimit\RateLimiter;

/**
 * Shared request pipeline: path expansion, parameter routing, encoding, rate limiting, one 429 retry,
 * error mapping and response decoding.
 */
abstract class BaseClient
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://api.zid.sa';

    /** Per-call option keys accepted by every method's $options argument. */
    public const OPTION_KEYS = ['headers', 'query', 'body', 'language', 'currency', 'timeout', 'content_type'];

    private const COMMON_CONFIG = ['base_url', 'language', 'timeout', 'transport', 'rate_limiter',
        'retry_on_429', 'max_retry_after', 'sleeper', 'user_agent'];

    protected string $baseUrl = self::DEFAULT_BASE_URL;
    protected string $language = 'ar';
    protected float $timeout = 30.0;
    protected Transport $transport;
    protected ?RateLimiter $rateLimiter = null;
    protected bool $retryOn429 = true;
    protected int $maxRetryAfter = 30;
    protected string $userAgent;
    protected ?Response $lastResponse = null;

    /** @var callable(float): void */
    protected $sleeper;

    /**
     * @param array<string, mixed> $config
     * @param list<string> $extraKeys config keys handled by the subclass
     */
    protected function configure(array $config, array $extraKeys): void
    {
        $unknown = array_diff(array_keys($config), self::COMMON_CONFIG, $extraKeys);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown config key(s): ' . implode(', ', $unknown)
                . '. Allowed: ' . implode(', ', array_merge(self::COMMON_CONFIG, $extraKeys)));
        }
        if (isset($config['base_url'])) {
            $base = rtrim((string) $config['base_url'], '/');
            if (!preg_match('#^https?://#i', $base)) {
                throw new InvalidArgumentException('base_url must start with http:// or https://');
            }
            $this->baseUrl = $base;
        }
        $this->language = (string) ($config['language'] ?? 'ar');
        $this->timeout = (float) ($config['timeout'] ?? 30.0);
        $transport = $config['transport'] ?? null;
        if ($transport !== null && !$transport instanceof Transport) {
            throw new InvalidArgumentException('transport must implement ' . Transport::class . ' (wrap closures in CallableTransport).');
        }
        $this->transport = $transport ?? new CurlTransport();
        $limiter = $config['rate_limiter'] ?? null;
        if ($limiter !== null && !$limiter instanceof RateLimiter) {
            throw new InvalidArgumentException('rate_limiter must implement ' . RateLimiter::class);
        }
        $this->rateLimiter = $limiter;
        $this->retryOn429 = (bool) ($config['retry_on_429'] ?? true);
        $this->maxRetryAfter = (int) ($config['max_retry_after'] ?? 30);
        $sleeper = $config['sleeper'] ?? null;
        if ($sleeper !== null && !is_callable($sleeper)) {
            throw new InvalidArgumentException('sleeper must be callable(float $seconds): void');
        }
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
        $this->userAgent = (string) ($config['user_agent'] ?? 'zid-devkit-sdk-php/' . self::VERSION . ' (unofficial)');
    }

    /** The last raw HTTP response (status, headers incl. X-Request-Id, body). */
    public function lastResponse(): ?Response
    {
        return $this->lastResponse;
    }

    /**
     * Escape hatch: call any endpoint.
     *
     * $path is relative to base_url (e.g. "/v1/managers/store/orders"); absolute URLs are refused so
     * credentials can never be sent to another host.
     *
     * @param array{headers?: array<string,string>, query?: array<string,mixed>, body?: mixed,
     *   content_type?: 'json'|'form'|'multipart', language?: string, currency?: string, timeout?: float} $options
     */
    public function request(string $method, string $path, array $options = []): mixed
    {
        $this->assertOptions($options);
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) || str_starts_with($path, '//')) {
            throw new InvalidArgumentException('request() takes a path relative to base_url, not an absolute URL.');
        }
        $path = '/' . ltrim($path, '/');
        $method = strtoupper($method);
        $endpoint = ['method' => $method, 'path' => $path, 'ct' => $options['content_type'] ?? null, 'generic' => true];
        $body = $options['body'] ?? null;
        return $this->execute($endpoint, $path, (array) ($options['query'] ?? []), $body, $options);
    }

    /**
     * Iterate every item of a GET list endpoint (see Paginator for the supported styles).
     *
     * @param array<string, mixed> $spec e.g. ['items' => 'orders', 'size_param' => 'per_page']
     * @return \Generator<int, mixed>
     */
    public function paginate(string $path, array $params = [], array $spec = [], array $options = []): \Generator
    {
        return Paginator::iterate(
            fn (array $query): mixed => $this->request('GET', $path, ['query' => $query] + $options),
            $params,
            $spec
        );
    }

    /**
     * @internal used by generated resources
     * @return \Generator<int, mixed>
     */
    public function paginateWith(callable $fetchPage, array $params, array $spec): \Generator
    {
        return Paginator::iterate($fetchPage, $params, $spec);
    }

    /**
     * @internal used by generated resources
     * @param array<string, mixed> $endpoint generated endpoint metadata
     * @param array<string, int|string> $pathArgs
     */
    public function callEndpoint(array $endpoint, array $pathArgs, mixed $params, array $options): mixed
    {
        $this->assertOptions($options);
        $params = is_array($params) ? $params : [];
        foreach ($endpoint['required'] ?? [] as $name) {
            if (!array_key_exists($name, $params) || $params[$name] === null || $params[$name] === '') {
                throw new InvalidArgumentException(sprintf('%s requires the "%s" parameter. %s',
                    $endpoint['name'] ?? $endpoint['path'], $name, $endpoint['required_reason'] ?? ''));
            }
        }

        $path = $this->expandPath($endpoint['path'], $pathArgs);
        $query = [];
        $body = null;
        $in = $endpoint['in'] ?? 'body';
        if ($in === 'query') {
            $query = $params;
        } elseif ($in === 'mixed') {
            $queryNames = $endpoint['query'] ?? [];
            foreach ($params as $key => $value) {
                if (in_array($key, $queryNames, true)) {
                    $query[$key] = $value;
                } else {
                    $body[$key] = $value;
                }
            }
        } else {
            $body = $params === [] ? null : $params;
        }
        if (isset($options['query'])) {
            $query = array_merge($query, (array) $options['query']);
        }
        if (array_key_exists('body', $options)) {
            $body = $options['body'];
        }
        return $this->execute($endpoint, $path, $query, $body, $options);
    }

    /**
     * @param array<string, mixed> $endpoint
     * @param array<string, mixed> $options
     */
    private function execute(array $endpoint, string $path, array $query, mixed $body, array $options): mixed
    {
        $method = $endpoint['method'];
        $headers = $this->buildHeaders($path, $endpoint, $options);
        $payload = null;
        if ($body !== null && $method !== 'GET' && $method !== 'HEAD') {
            [$payload, $contentType] = Encoder::body($body, $options['content_type'] ?? $endpoint['ct'] ?? null);
            $headers['Content-Type'] = $contentType;
        }
        foreach ((array) ($options['headers'] ?? []) as $name => $value) {
            foreach (array_keys($headers) as $existing) {
                if (strcasecmp((string) $existing, (string) $name) === 0) {
                    unset($headers[$existing]);
                }
            }
            if ($value !== null) {
                $headers[(string) $name] = (string) $value;
            }
        }

        $queryString = $query === [] ? '' : Encoder::query($query);
        $url = $this->baseUrl . $path . ($queryString === '' ? '' : '?' . $queryString);
        $request = new Request($method, $url, $headers, $payload, (float) ($options['timeout'] ?? $this->timeout));

        $retried = false;
        while (true) {
            $this->rateLimiter?->acquire($this->rateLimitKey());
            $response = $this->transport->send($request);
            $this->lastResponse = $response;
            $this->afterResponse($response);
            $decoded = Encoder::decode($response);

            if ($response->status === 429 && $this->retryOn429 && !$retried) {
                $wait = ErrorParser::retryAfter($response) ?? 2;
                if ($wait <= $this->maxRetryAfter) {
                    ($this->sleeper)((float) $wait);
                    $retried = true;
                    continue;
                }
            }
            if ($response->status >= 400) {
                $exception = ErrorParser::toException($response, $decoded, $method, $path);
                throw $exception;
            }
            return $decoded;
        }
    }

    /** @param array<string, int|string> $args */
    private function expandPath(string $template, array $args): string
    {
        return (string) preg_replace_callback('/\{([^}]+)\}/', static function (array $m) use ($args, $template): string {
            $value = $args[$m[1]] ?? null;
            if ($value === null || $value === '') {
                throw new InvalidArgumentException("Missing path parameter {$m[1]} for {$template}");
            }
            return rawurlencode((string) $value);
        }, $template);
    }

    /** @param array<string, mixed> $options */
    private function assertOptions(array $options): void
    {
        $unknown = array_diff(array_keys($options), self::OPTION_KEYS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown option(s): ' . implode(', ', $unknown)
                . '. Request fields go in $params; $options accepts: ' . implode(', ', self::OPTION_KEYS));
        }
    }

    /**
     * @param array<string, mixed> $endpoint
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    abstract protected function buildHeaders(string $path, array $endpoint, array $options): array;

    protected function rateLimitKey(): string
    {
        return 'default';
    }

    protected function afterResponse(Response $response): void
    {
    }
}
