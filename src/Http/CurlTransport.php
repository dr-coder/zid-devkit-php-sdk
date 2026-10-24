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
 * Default transport built on ext-curl. Redirects are not followed (credentials must never be
 * replayed to another host).
 */
final class CurlTransport implements Transport
{
    /**
     * @param array<int, mixed> $curlOptions extra CURLOPT_* values (e.g. proxy settings)
     */
    public function __construct(private readonly array $curlOptions = [], private readonly float $connectTimeout = 10.0)
    {
        if (!function_exists('curl_init')) {
            throw new TransportException('ext-curl is not available; pass a custom Transport.');
        }
    }

    public function send(Request $request): Response
    {
        $ch = curl_init($request->url);
        if ($ch === false) {
            throw new TransportException('curl_init failed');
        }

        $lines = ['Expect:'];
        foreach ($request->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $responseHeaders = [];
        $options = [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => max(1, (int) round($request->timeout * 1000)),
            CURLOPT_CONNECTTIMEOUT_MS => max(1, (int) round($this->connectTimeout * 1000)),
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'HTTP/')) {
                    $responseHeaders = []; // new response block (100-continue, proxies)
                } elseif ($trimmed !== '' && str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $responseHeaders[strtolower(trim($name))][] = trim($value);
                }
                return strlen($line);
            },
        ];
        if ($request->method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        curl_setopt_array($ch, $this->curlOptions + $options);

        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            throw new TransportException(sprintf('Network error calling %s %s: [%d] %s',
                $request->method, (string) parse_url($request->url, PHP_URL_PATH), $errno, $error));
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return new Response($status, $responseHeaders, is_string($body) ? $body : '');
    }
}
