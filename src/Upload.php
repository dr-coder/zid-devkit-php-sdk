<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk;

use ZidDevkit\Sdk\Exception\InvalidArgumentException;

/**
 * A file to send in a multipart/form-data request. Any request whose params contain an Upload
 * (or a \CURLFile / \SplFileInfo) is encoded as multipart automatically.
 */
final class Upload
{
    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'bmp' => 'image/bmp', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        'pdf' => 'application/pdf', 'csv' => 'text/csv', 'txt' => 'text/plain', 'json' => 'application/json',
        'xls' => 'application/vnd.ms-excel', 'zip' => 'application/zip', 'mp4' => 'video/mp4',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    private function __construct(
        public readonly string $contents,
        public readonly string $filename,
        public readonly string $contentType,
    ) {
    }

    public static function fromPath(string $path, ?string $filename = null, ?string $contentType = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException("File not readable: {$path}");
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException("Could not read file: {$path}");
        }
        $name = $filename ?? basename($path);
        return new self($contents, $name, $contentType ?? self::guessType($name));
    }

    public static function fromString(string $contents, string $filename, ?string $contentType = null): self
    {
        return new self($contents, $filename, $contentType ?? self::guessType($filename));
    }

    /** Normalizes Upload, \CURLFile and \SplFileInfo values; returns null for anything else. */
    public static function from(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }
        if ($value instanceof \CURLFile) {
            return self::fromPath($value->getFilename(), $value->getPostFilename() ?: null, $value->getMimeType() ?: null);
        }
        if ($value instanceof \SplFileInfo) {
            return self::fromPath($value->getPathname());
        }
        return null;
    }

    public static function guessType(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return self::TYPES[$ext] ?? 'application/octet-stream';
    }

    public function __debugInfo(): array
    {
        return ['filename' => $this->filename, 'contentType' => $this->contentType, 'bytes' => strlen($this->contents)];
    }
}
