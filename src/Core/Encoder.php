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
use ZidDevkit\Sdk\Upload;

/**
 * Query-string, JSON, form-urlencoded and multipart encoding.
 *
 * Nested arrays are flattened PHP/Laravel style for query/form/multipart:
 *   ['name' => ['ar' => 'x']]        -> name[ar]=x
 *   ['ids' => [1, 2]]                -> ids[]=1&ids[]=2   (a key already ending in [] is not doubled)
 *   ['customers' => [['name' => 'a']]] -> customers[0][name]=a
 * Booleans: query "true"/"false"; form & multipart "1"/"0" (accepted by Laravel's boolean rule).
 * Null values are omitted (JSON bodies keep null so PATCH can clear fields).
 * @internal
 */
final class Encoder
{
    public static function query(array $params): string
    {
        $pairs = [];
        foreach (self::flatten($params, 'true', 'false') as [$key, $value]) {
            if ($value instanceof Upload) {
                throw new InvalidArgumentException("Files cannot be sent in the query string ('{$key}').");
            }
            $pairs[] = rawurlencode($key) . '=' . rawurlencode($value);
        }
        return implode('&', $pairs);
    }

    public static function containsUpload(mixed $value): bool
    {
        if (Upload::from($value) !== null) {
            return true;
        }
        if ($value instanceof \stdClass) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::containsUpload($item)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Encodes a request body.
     *
     * @param string|null $contentType 'json' | 'form' | 'multipart' | null (json)
     * @return array{0: string, 1: string} [payload, Content-Type header]
     */
    public static function body(mixed $body, ?string $contentType): array
    {
        if (is_string($body)) {
            return [$body, self::mime($contentType ?? 'json')];
        }
        if (self::containsUpload($body)) {
            $contentType = 'multipart';
        }
        if ($contentType === 'multipart' || $contentType === 'form') {
            if ($body instanceof \stdClass || $body instanceof \JsonSerializable) {
                $body = self::toArray($body);
            }
            if (!is_array($body)) {
                throw new InvalidArgumentException('Form and multipart bodies must be arrays.');
            }
            $pairs = self::flatten($body, '1', '0');
            if ($contentType === 'multipart') {
                return self::multipart($pairs);
            }
            $encoded = [];
            foreach ($pairs as [$key, $value]) {
                $encoded[] = rawurlencode($key) . '=' . rawurlencode((string) $value);
            }
            return [implode('&', $encoded), 'application/x-www-form-urlencoded'];
        }
        try {
            $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('Request body is not JSON-encodable: ' . $e->getMessage(), 0, $e);
        }
        return [$json, 'application/json'];
    }

    /**
     * @return list<array{0: string, 1: string|Upload}>
     */
    public static function flatten(array $data, string $true, string $false): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            self::walk((string) $key, $value, $out, $true, $false);
        }
        return $out;
    }

    /** @param list<array{0: string, 1: string|Upload}> $out */
    private static function walk(string $key, mixed $value, array &$out, string $true, string $false): void
    {
        if ($value === null) {
            return;
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        $upload = Upload::from($value);
        if ($upload !== null) {
            $out[] = [$key, $upload];
            return;
        }
        if ($value instanceof \stdClass || $value instanceof \JsonSerializable) {
            $value = self::toArray($value);
        }
        if (is_array($value)) {
            $isList = array_is_list($value);
            $endsWithBrackets = str_ends_with($key, '[]');
            $base = $endsWithBrackets ? substr($key, 0, -2) : $key;
            foreach ($value as $index => $item) {
                $nested = is_array($item) || $item instanceof \stdClass || $item instanceof \JsonSerializable;
                if ($isList) {
                    $sub = $nested ? $base . '[' . $index . ']' : $base . '[]';
                } else {
                    $sub = $base . '[' . $index . ']';
                }
                self::walk($sub, $item, $out, $true, $false);
            }
            return;
        }
        if (is_bool($value)) {
            $out[] = [$key, $value ? $true : $false];
            return;
        }
        if (is_int($value) || is_string($value)) {
            $out[] = [$key, (string) $value];
            return;
        }
        if (is_float($value)) {
            $out[] = [$key, rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') ?: '0'];
            return;
        }
        if ($value instanceof \Stringable) {
            $out[] = [$key, (string) $value];
            return;
        }
        if ($value instanceof \DateTimeInterface) {
            $out[] = [$key, $value->format(\DateTimeInterface::ATOM)];
            return;
        }
        throw new InvalidArgumentException("Unsupported value type for '{$key}': " . get_debug_type($value));
    }

    private static function toArray(mixed $value): mixed
    {
        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
        }
        return $value instanceof \stdClass ? (array) $value : $value;
    }

    /**
     * @param list<array{0: string, 1: string|Upload}> $pairs
     * @return array{0: string, 1: string}
     */
    private static function multipart(array $pairs): array
    {
        $boundary = '----zid-devkit-' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($pairs as [$key, $value]) {
            $name = self::quote($key);
            $body .= "--{$boundary}\r\n";
            if ($value instanceof Upload) {
                $body .= "Content-Disposition: form-data; name=\"{$name}\"; filename=\"" . self::quote($value->filename) . "\"\r\n";
                $body .= "Content-Type: {$value->contentType}\r\n\r\n";
                $body .= $value->contents . "\r\n";
            } else {
                $body .= "Content-Disposition: form-data; name=\"{$name}\"\r\n\r\n";
                $body .= $value . "\r\n";
            }
        }
        $body .= "--{$boundary}--\r\n";
        return [$body, 'multipart/form-data; boundary=' . $boundary];
    }

    private static function quote(string $value): string
    {
        return str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value);
    }

    private static function mime(string $contentType): string
    {
        return match ($contentType) {
            'json' => 'application/json',
            'form' => 'application/x-www-form-urlencoded',
            'multipart' => 'multipart/form-data',
            default => $contentType,
        };
    }

    /** Decodes a response body: JSON when it looks like JSON, otherwise the raw string; null when empty. */
    public static function decode(Response $response): mixed
    {
        $body = $response->body;
        if (trim($body) === '') {
            return null;
        }
        $type = strtolower($response->header('content-type') ?? '');
        $first = ltrim($body)[0] ?? '';
        if (str_contains($type, 'json') || $first === '{' || $first === '[') {
            try {
                return json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            } catch (\JsonException) {
                return $body;
            }
        }
        return $body;
    }
}
