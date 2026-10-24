<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Exception;

/**
 * An HTTP error (status >= 400) returned by the Zid API.
 *
 * Branch on getZidCode() (e.g. ERROR_SESSION_INVALID, APP_PERMISSIONS_PENDING_APPROVAL), never on the
 * localized message text.
 */
class ZidException extends \RuntimeException implements ExceptionInterface
{
    public function __construct(
        string $message,
        private readonly int $status,
        private readonly ?string $zidCode = null,
        private readonly mixed $body = null,
        private readonly ?string $requestId = null,
        private readonly mixed $validations = null,
        private readonly string $method = '',
        private readonly string $path = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** HTTP status code. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** Zid error code (message.code / error.code / OAuth error), if any. */
    public function getZidCode(): ?string
    {
        return $this->zidCode;
    }

    /** Decoded response body (array, string or null). */
    public function getBody(): mixed
    {
        return $this->body;
    }

    /** X-Request-Id response header — include it when escalating to Zid. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /** Field errors: message.validations, error.fields, DRF field errors or FastAPI detail[]. */
    public function getValidations(): mixed
    {
        return $this->validations;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    /** Request path (no host, no query string). */
    public function getPath(): string
    {
        return $this->path;
    }
}
