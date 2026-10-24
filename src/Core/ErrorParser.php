<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

use ZidDevkit\Sdk\Exception\AuthenticationException;
use ZidDevkit\Sdk\Exception\NotFoundException;
use ZidDevkit\Sdk\Exception\PermissionDeniedException;
use ZidDevkit\Sdk\Exception\RateLimitException;
use ZidDevkit\Sdk\Exception\ServerException;
use ZidDevkit\Sdk\Exception\ValidationException;
use ZidDevkit\Sdk\Exception\ZidException;
use ZidDevkit\Sdk\Http\Response;

/**
 * Turns Zid error envelopes into exceptions. Handles:
 *  - manager API: {"status":"error","message":{"code","description","validations"}}
 *  - generic:     {"success":false,"error":{"code","message","fields"}}
 *  - DRF:         {"detail": "..."} / {"non_field_errors": [...]} / {"field": ["msg"]}
 *  - FastAPI:     {"detail": [{"loc","msg","type"}]}
 *  - OAuth:       {"error": "...", "error_description": "..."}
 * @internal
 */
final class ErrorParser
{
    /**
     * @return array{code: ?string, message: string, validations: mixed}
     */
    public static function parse(int $status, mixed $body): array
    {
        $code = null;
        $message = null;
        $validations = null;

        if (is_array($body) && !array_is_list($body)) {
            $m = $body['message'] ?? null;
            if (is_array($m)) {
                $code = self::str($m['code'] ?? null);
                $message = self::str($m['description'] ?? null) ?? self::str($m['name'] ?? null);
                if (!empty($m['validations'])) {
                    $validations = $m['validations'];
                }
            } elseif (is_string($m) && $m !== '') {
                $message = $m;
            }

            $e = $body['error'] ?? null;
            if (is_array($e)) {
                $code ??= self::str($e['code'] ?? null);
                $message ??= self::str($e['message'] ?? null);
                if (!empty($e['fields'])) {
                    $validations ??= $e['fields'];
                }
            } elseif (is_string($e) && $e !== '') {
                $code ??= $e;
                $message ??= self::str($body['error_description'] ?? null) ?? $e;
            }

            $detail = $body['detail'] ?? null;
            if (is_string($detail) && $detail !== '') {
                $message ??= $detail;
            } elseif (is_array($detail) && $detail !== []) {
                $validations ??= $detail;
                $first = $detail[0] ?? null;
                $message ??= is_array($first) ? self::str($first['msg'] ?? null) : self::str($first);
            }

            if (!empty($body['non_field_errors']) && is_array($body['non_field_errors'])) {
                $message ??= implode('; ', array_map('strval', $body['non_field_errors']));
            }

            if (isset($body['code']) && is_scalar($body['code'])) {
                $code ??= (string) $body['code'];
            }

            if ($message === null) {
                // DRF field errors: {"sku": ["already exists"], ...}
                $fieldErrors = [];
                foreach ($body as $field => $errors) {
                    if (is_array($errors) && $errors !== [] && array_is_list($errors) && is_string($errors[0])) {
                        $fieldErrors[$field] = $errors;
                    }
                }
                if ($fieldErrors !== []) {
                    $validations ??= $fieldErrors;
                    $parts = [];
                    foreach ($fieldErrors as $field => $errors) {
                        $parts[] = $field . ': ' . implode(' ', $errors);
                    }
                    $message = implode('; ', $parts);
                }
            }
        } elseif (is_array($body) && $body !== []) {
            $strings = array_filter($body, 'is_string');
            if ($strings !== []) {
                $message = implode('; ', $strings);
            }
        } elseif (is_string($body) && trim($body) !== '') {
            $message = mb_substr(trim(strip_tags($body)), 0, 300);
        }

        return ['code' => $code, 'message' => $message ?? "HTTP {$status}", 'validations' => $validations];
    }

    public static function toException(Response $response, mixed $body, string $method, string $path): ZidException
    {
        $status = $response->status;
        $parsed = self::parse($status, $body);
        $requestId = $response->requestId();

        $text = "Zid API error: HTTP {$status}";
        if ($parsed['code'] !== null) {
            $text .= " [{$parsed['code']}]";
        }
        $text .= ' ' . $parsed['message'];
        if ($parsed['validations'] !== null) {
            $json = json_encode($parsed['validations'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($json) && !str_contains($parsed['message'], $json)) {
                $text .= ' ' . (mb_strlen($json) > 500 ? mb_substr($json, 0, 500) . '…' : $json);
            }
        }
        $text .= " ({$method} {$path}" . ($requestId !== null ? ", X-Request-Id: {$requestId}" : '') . ')';

        $class = match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 422 => ValidationException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => ZidException::class,
        };
        $exception = new $class($text, $status, $parsed['code'], $body, $requestId, $parsed['validations'], $method, $path);
        if ($exception instanceof RateLimitException) {
            $exception->withRetryAfter(self::retryAfter($response));
        }
        return $exception;
    }

    /** Retry-After in whole seconds (delta-seconds or HTTP-date), or null when absent/unparseable. */
    public static function retryAfter(Response $response): ?int
    {
        $value = $response->header('retry-after');
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (is_numeric($value)) {
            return max(0, (int) ceil((float) $value));
        }
        $time = strtotime($value);
        return $time === false ? null : max(0, $time - time());
    }

    private static function str(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return null;
    }
}
