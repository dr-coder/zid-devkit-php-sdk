<?php

/*
 * zid-devkit/sdk — Unofficial — generated from docs.zid.sa by Zid DevKit; not affiliated with or endorsed by Zid.
 * Switch to Zid's official SDK when it ships. Runtime file copied by gen_sdk.py — edit the source in
 * skills/zid-dev/scripts/sdk_runtime/, not this copy.
 */

declare(strict_types=1);

namespace ZidDevkit\Sdk\Core;

/**
 * Minimal cookie jar for the storefront customer session (one API host, so domain/path are ignored).
 * @internal
 */
final class CookieJar
{
    /** @var array<string, string> */
    private array $cookies = [];

    /** @param array<string, string> $initial */
    public function __construct(array $initial = [])
    {
        foreach ($initial as $name => $value) {
            $this->cookies[(string) $name] = (string) $value;
        }
    }

    /** @param list<string> $setCookieHeaders */
    public function absorb(array $setCookieHeaders): void
    {
        foreach ($setCookieHeaders as $header) {
            $parts = explode(';', $header);
            $pair = trim(array_shift($parts));
            if ($pair === '' || !str_contains($pair, '=')) {
                continue;
            }
            [$name, $value] = explode('=', $pair, 2);
            $name = trim($name);
            $value = trim($value, " \t\"");
            $expired = $value === '' || strtolower($value) === 'deleted';
            foreach ($parts as $attribute) {
                [$attr, $attrValue] = array_pad(explode('=', trim($attribute), 2), 2, '');
                $attr = strtolower(trim($attr));
                if ($attr === 'max-age' && is_numeric(trim($attrValue)) && (int) $attrValue <= 0) {
                    $expired = true;
                } elseif ($attr === 'expires') {
                    $time = strtotime(trim($attrValue));
                    if ($time !== false && $time <= time()) {
                        $expired = true;
                    }
                }
            }
            if ($expired) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
    }

    public function header(): ?string
    {
        if ($this->cookies === []) {
            return null;
        }
        $pairs = [];
        foreach ($this->cookies as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        return implode('; ', $pairs);
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->cookies;
    }

    /** @param array<string, string> $cookies */
    public function replace(array $cookies): void
    {
        $this->cookies = [];
        foreach ($cookies as $name => $value) {
            $this->cookies[(string) $name] = (string) $value;
        }
    }
}
